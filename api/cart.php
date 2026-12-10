<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

/**
 * Fetch the authenticated user's cart items and compute server-side totals.
 */
function fetchCartSummary(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare("
        SELECT c.product_id, c.qty, p.title, p.price_cents, p.stock, p.img_url
        FROM cart_items c
        JOIN products p ON p.id = c.product_id
        WHERE c.user_id = :user_id
        ORDER BY c.id ASC
    ");
    $stmt->execute([':user_id' => $userId]);
    $rows = $stmt->fetchAll();

    $items = [];
    $subtotalCents = 0;
    $totalQty = 0;

    foreach ($rows as $row) {
        $qty = (int)$row['qty'];
        $priceCents = (int)$row['price_cents'];
        $lineTotalCents = $qty * $priceCents;

        $items[] = [
            'product_id' => (int)$row['product_id'],
            'title' => $row['title'],
            'qty' => $qty,
            'stock' => (int)$row['stock'],
            'price_cents' => $priceCents,
            'line_total_cents' => $lineTotalCents,
            'img_url' => $row['img_url'],
        ];
        $subtotalCents += $lineTotalCents;
        $totalQty += $qty;
    }

    return [
        'items' => $items,
        'subtotal_cents' => $subtotalCents,
        'total_qty' => $totalQty,
    ];
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $userId = requireAuth('Please login to view your cart');
    try {
        $cart = fetchCartSummary(getDB(), $userId);
        jsonResponse(array_merge(['ok' => true, 'csrf_token' => csrfToken()], $cart));
    } catch (Throwable $e) {
        logAndError('cart.get', $e, 'Unable to load cart');
    }
}

if ($method !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$userId = requireAuth('Please login to update your cart');
$input = readJsonInput();
requireCsrf($input);

$action = (string)($input['action'] ?? '');
$productId = isset($input['product_id']) && is_numeric($input['product_id']) ? (int)$input['product_id'] : 0;

try {
    $pdo = getDB();

    if ($action === 'clear') {
        $stmt = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :user_id");
        $stmt->execute([':user_id' => $userId]);
        $cart = fetchCartSummary($pdo, $userId);
        jsonResponse(array_merge(['ok' => true, 'csrf_token' => csrfToken()], $cart));
    }

    if ($productId <= 0) {
        jsonResponse(['error' => 'Valid product_id is required'], 422);
    }

    $prodStmt = $pdo->prepare("SELECT id, title, stock FROM products WHERE id = :id LIMIT 1");
    $prodStmt->execute([':id' => $productId]);
    $product = $prodStmt->fetch();

    if (!$product) {
        jsonResponse(['error' => 'Product not found'], 404);
    }

    $stock = (int)$product['stock'];

    if ($action === 'add') {
        $addQty = isset($input['qty']) && is_numeric($input['qty']) ? (int)$input['qty'] : 1;
        if ($addQty <= 0 || $addQty > 50) {
            jsonResponse(['error' => 'Quantity must be between 1 and 50'], 422);
        }

        $curStmt = $pdo->prepare("SELECT qty FROM cart_items WHERE user_id = :uid AND product_id = :pid LIMIT 1");
        $curStmt->execute([':uid' => $userId, ':pid' => $productId]);
        $currentQty = (int)($curStmt->fetchColumn() ?: 0);
        $targetQty = $currentQty + $addQty;

        if ($targetQty > $stock) {
            jsonResponse(['error' => "Insufficient stock for {$product['title']} (available: {$stock})"], 409);
        }

        $upsert = $pdo->prepare("
            INSERT INTO cart_items (user_id, product_id, qty)
            VALUES (:uid, :pid, :qty)
            ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)
        ");
        $upsert->execute([':uid' => $userId, ':pid' => $productId, ':qty' => $addQty]);

        $cart = fetchCartSummary($pdo, $userId);
        jsonResponse(array_merge(['ok' => true, 'csrf_token' => csrfToken()], $cart));
    }

    if ($action === 'set_qty') {
        $qty = isset($input['qty']) && is_numeric($input['qty']) ? (int)$input['qty'] : -1;

        if ($qty <= 0) {
            $del = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :uid AND product_id = :pid");
            $del->execute([':uid' => $userId, ':pid' => $productId]);
        } else {
            if ($qty > $stock) {
                jsonResponse(['error' => "Insufficient stock for {$product['title']} (available: {$stock})"], 409);
            }
            $upsert = $pdo->prepare("
                INSERT INTO cart_items (user_id, product_id, qty)
                VALUES (:uid, :pid, :qty)
                ON DUPLICATE KEY UPDATE qty = VALUES(qty)
            ");
            $upsert->execute([':uid' => $userId, ':pid' => $productId, ':qty' => $qty]);
        }

        $cart = fetchCartSummary($pdo, $userId);
        jsonResponse(array_merge(['ok' => true, 'csrf_token' => csrfToken()], $cart));
    }

    jsonResponse(['error' => 'Unknown cart action'], 400);
} catch (Throwable $e) {
    logAndError('cart.post', $e, 'Unable to update cart');
}
