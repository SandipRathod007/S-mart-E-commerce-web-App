<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$userId = requireAuth('Please login before checkout');
$input = readJsonInput();
requireCsrf($input);

try {
    $pdo = getDB();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT c.product_id, c.qty, p.title, p.price_cents, p.stock
        FROM cart_items c
        JOIN products p ON p.id = c.product_id
        WHERE c.user_id = :user_id
        FOR UPDATE
    ");
    $stmt->execute([':user_id' => $userId]);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        $pdo->rollBack();
        jsonResponse(['error' => 'Cart is empty'], 400);
    }

    $serverTotalCents = 0;
    foreach ($rows as $r) {
        $qty = (int)$r['qty'];
        $stock = (int)$r['stock'];
        $priceCents = (int)$r['price_cents'];

        if ($qty <= 0 || $qty > $stock) {
            $pdo->rollBack();
            jsonResponse(['error' => "Insufficient stock for {$r['title']} (available: {$stock})"], 409);
        }
        $serverTotalCents += ($priceCents * $qty);
    }

    $rzpKeyId = trim((string)($_ENV['RZP_KEY_ID'] ?? ''));
    $rzpKeySecret = trim((string)($_ENV['RZP_KEY_SECRET'] ?? ''));
    $isDemoMode = (
        $rzpKeyId === ''
        || str_contains($rzpKeyId, 'yourKeyHere')
        || $rzpKeySecret === ''
        || str_contains($rzpKeySecret, 'yourSecretHere')
    );

    $orderRef = ($isDemoMode ? 'order_demo_' : 'order_rzp_') . bin2hex(random_bytes(6));
    $paymentRef = $isDemoMode ? ('pay_demo_' . bin2hex(random_bytes(6))) : null;
    $status = $isDemoMode ? 'paid' : 'pending';

    $orderStmt = $pdo->prepare("
        INSERT INTO orders (user_id, total_cents, status, razorpay_order_id, razorpay_payment_id)
        VALUES (:user_id, :total_cents, :status, :rzp_order_id, :rzp_payment_id)
    ");
    $orderStmt->execute([
        ':user_id' => $userId,
        ':total_cents' => $serverTotalCents,
        ':status' => $status,
        ':rzp_order_id' => $orderRef,
        ':rzp_payment_id' => $paymentRef,
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $itemStmt = $pdo->prepare("
        INSERT INTO order_items (order_id, product_id, qty, unit_price_cents)
        VALUES (:order_id, :product_id, :qty, :unit_price_cents)
    ");
    $decStockStmt = $pdo->prepare("
        UPDATE products SET stock = stock - :qty WHERE id = :pid AND stock >= :qty
    ");

    foreach ($rows as $r) {
        $qty = (int)$r['qty'];
        $pid = (int)$r['product_id'];
        $priceCents = (int)$r['price_cents'];

        $itemStmt->execute([
            ':order_id' => $orderId,
            ':product_id' => $pid,
            ':qty' => $qty,
            ':unit_price_cents' => $priceCents,
        ]);

        $decStockStmt->execute([':qty' => $qty, ':pid' => $pid]);
        if ($decStockStmt->rowCount() === 0) {
            throw new RuntimeException("Stock update failed for product ID {$pid}");
        }
    }

    $clearCart = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :user_id");
    $clearCart->execute([':user_id' => $userId]);

    $pdo->commit();

    jsonResponse([
        'ok' => true,
        'csrf_token' => csrfToken(),
        'demo_mode' => $isDemoMode,
        'order' => [
            'id' => $orderId,
            'total_cents' => $serverTotalCents,
            'currency' => 'INR',
            'status' => $status,
            'razorpay_order_id' => $orderRef,
            'razorpay_payment_id' => $paymentRef,
        ],
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    logAndError('checkout.post', $e, 'Checkout failed');
}
