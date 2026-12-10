<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

/**
 * Fetch the authenticated user's saved wishlist items.
 */
function getWishlistItems(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare("
        SELECT w.product_id, p.title, p.price_cents, p.img_url, p.brand, p.stock
        FROM wishlist w
        JOIN products p ON p.id = w.product_id
        WHERE w.user_id = :uid
        ORDER BY w.id DESC
    ");
    $stmt->execute([':uid' => $userId]);
    return $stmt->fetchAll();
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $userId = requireAuth('Login required for wishlist');
    try {
        $items = getWishlistItems(getDB(), $userId);
        jsonResponse(['ok' => true, 'csrf_token' => csrfToken(), 'items' => $items]);
    } catch (Throwable $e) {
        logAndError('wishlist.get', $e, 'Unable to load wishlist');
    }
}

if ($method !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$userId = requireAuth('Login required for wishlist');
$input = readJsonInput();
requireCsrf($input);

$action = (string)($input['action'] ?? 'toggle');
$productId = isset($input['product_id']) && is_numeric($input['product_id']) ? (int)$input['product_id'] : 0;
if ($productId <= 0) {
    jsonResponse(['error' => 'Valid product_id required'], 422);
}

try {
    $pdo = getDB();

    if ($action === 'remove') {
        $del = $pdo->prepare("DELETE FROM wishlist WHERE user_id = :uid AND product_id = :pid");
        $del->execute([':uid' => $userId, ':pid' => $productId]);
    } elseif ($action === 'add' || $action === 'toggle') {
        $prodStmt = $pdo->prepare("SELECT id FROM products WHERE id = :pid LIMIT 1");
        $prodStmt->execute([':pid' => $productId]);
        if (!$prodStmt->fetch()) {
            jsonResponse(['error' => 'Product not found'], 404);
        }

        $chk = $pdo->prepare("SELECT id FROM wishlist WHERE user_id = :uid AND product_id = :pid LIMIT 1");
        $chk->execute([':uid' => $userId, ':pid' => $productId]);
        $exists = (bool)$chk->fetch();

        if ($action === 'toggle' && $exists) {
            $del = $pdo->prepare("DELETE FROM wishlist WHERE user_id = :uid AND product_id = :pid");
            $del->execute([':uid' => $userId, ':pid' => $productId]);
        } elseif (!$exists) {
            $ins = $pdo->prepare("INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (:uid, :pid)");
            $ins->execute([':uid' => $userId, ':pid' => $productId]);
        }
    } else {
        jsonResponse(['error' => 'Unknown wishlist action'], 400);
    }

    jsonResponse(['ok' => true, 'csrf_token' => csrfToken(), 'items' => getWishlistItems($pdo, $userId)]);
} catch (Throwable $e) {
    logAndError('wishlist.post', $e, 'Unable to update wishlist');
}
