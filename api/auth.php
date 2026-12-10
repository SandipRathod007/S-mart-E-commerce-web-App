<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

const LOGIN_RL_WINDOW_SEC = 900;
const LOGIN_RL_MAX_USER_ATTEMPTS = 5;
const LOGIN_RL_MAX_IP_ATTEMPTS = 15;

/**
 * Return rate-limit bucket definitions for the current client IP and email.
 */
function loginRateBuckets(string $ip, string $email): array {
    return [
        ['id' => hash('sha256', "ip_email|{$ip}|{$email}"), 'max' => LOGIN_RL_MAX_USER_ATTEMPTS],
        ['id' => hash('sha256', "ip|{$ip}"), 'max' => LOGIN_RL_MAX_IP_ATTEMPTS],
    ];
}

/**
 * Read/update sliding-window timestamps for a bucket using flock, with session fallback.
 */
function withRateLimitBucket(string $bucketId, callable $mutator): mixed {
    $euid = function_exists('posix_geteuid') ? (string)posix_geteuid() : 'default';
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'smart_rate_limits_' . $euid;
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    $path = $dir . DIRECTORY_SEPARATOR . $bucketId . '.json';
    $fp = is_dir($dir) && is_writable($dir) ? @fopen($path, 'c+') : false;
    if ($fp === false) {
        if (!isset($_SESSION['_rl'][$bucketId]) || !is_array($_SESSION['_rl'][$bucketId])) {
            $_SESSION['_rl'][$bucketId] = [];
        }
        $cutoff = time() - LOGIN_RL_WINDOW_SEC;
        $timestamps = array_values(array_filter($_SESSION['_rl'][$bucketId], static fn($ts) => is_int($ts) && $ts > $cutoff));
        [$result, $updated] = $mutator($timestamps);
        $_SESSION['_rl'][$bucketId] = $updated;
        return $result;
    }

    try {
        flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($decoded)) {
            $decoded = [];
        }
        $cutoff = time() - LOGIN_RL_WINDOW_SEC;
        $timestamps = array_values(array_filter($decoded, static fn($ts) => is_int($ts) && $ts > $cutoff));
        [$result, $updated] = $mutator($timestamps);

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($updated));
        fflush($fp);
        flock($fp, LOCK_UN);
        return $result;
    } finally {
        fclose($fp);
    }
}

/**
 * Return Retry-After seconds if login is currently rate-limited, or null if allowed.
 */
function checkLoginRateLimit(string $ip, string $email): ?int {
    $now = time();
    $maxRetryAfter = null;

    foreach (loginRateBuckets($ip, $email) as $bucket) {
        $retryAfter = withRateLimitBucket($bucket['id'], static function (array $timestamps) use ($bucket, $now): array {
            if (count($timestamps) < $bucket['max']) {
                return [null, $timestamps];
            }
            $oldest = min($timestamps);
            $wait = max(1, ($oldest + LOGIN_RL_WINDOW_SEC) - $now);
            return [$wait, $timestamps];
        });

        if ($retryAfter !== null) {
            $maxRetryAfter = $maxRetryAfter === null ? $retryAfter : max($maxRetryAfter, $retryAfter);
        }
    }

    return $maxRetryAfter;
}

function recordFailedLogin(string $ip, string $email): void {
    $now = time();
    foreach (loginRateBuckets($ip, $email) as $bucket) {
        withRateLimitBucket($bucket['id'], static function (array $timestamps) use ($now): array {
            $timestamps[] = $now;
            return [true, $timestamps];
        });
    }
}

function clearLoginAttempts(string $ip, string $email): void {
    $userBucket = loginRateBuckets($ip, $email)[0];
    withRateLimitBucket($userBucket['id'], static fn(array $timestamps): array => [true, []]);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = getDB()->prepare("SELECT id, name, email, role FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => (int)$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
        jsonResponse(['ok' => true, 'user' => $user, 'csrf_token' => csrfToken()]);
    } catch (Throwable $e) {
        logAndError('auth.get', $e, 'Authentication service unavailable');
    }
}

if ($method !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$input = readJsonInput();
requireCsrf($input);

$action = $input['action'] ?? '';
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

try {
    $pdo = getDB();

    if ($action === 'register') {
        $name = trim((string)($input['name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            jsonResponse(['error' => 'Name must be 2-100 characters'], 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['error' => 'Valid email is required'], 422);
        }
        if (strlen($password) < 8) {
            jsonResponse(['error' => 'Password must be at least 8 characters'], 422);
        }

        $check = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
        $check->execute([':email' => $email]);
        if ($check->fetch()) {
            jsonResponse(['error' => 'Email already registered'], 409);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $insert = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, 'customer')");
        $insert->execute([
            ':name' => $name,
            ':email' => $email,
            ':hash' => $hash,
        ]);

        $userId = (int)$pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;

        jsonResponse([
            'ok' => true,
            'message' => 'Registered successfully',
            'csrf_token' => csrfToken(),
            'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => 'customer'],
        ], 201);
    }

    if ($action === 'login') {
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            jsonResponse(['error' => 'Email and password are required'], 422);
        }

        $retryAfter = checkLoginRateLimit($clientIp, $email);
        if ($retryAfter !== null) {
            header('Retry-After: ' . $retryAfter);
            $minutes = (int)ceil($retryAfter / 60);
            jsonResponse([
                'error' => "Too many failed login attempts. Try again in {$minutes} minute(s).",
                'retry_after' => $retryAfter,
            ], 429);
        }

        $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            recordFailedLogin($clientIp, $email);
            jsonResponse(['error' => 'Invalid credentials'], 401);
        }

        clearLoginAttempts($clientIp, $email);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];

        jsonResponse([
            'ok' => true,
            'message' => 'Logged in',
            'csrf_token' => csrfToken(),
            'user' => [
                'id' => (int)$user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
            ],
        ]);
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        session_start();
        session_regenerate_id(true);
        jsonResponse([
            'ok' => true,
            'message' => 'Logged out',
            'csrf_token' => csrfToken(),
        ]);
    }

    jsonResponse(['error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    logAndError('auth.post', $e, 'Authentication failed. Please try again.');
}
