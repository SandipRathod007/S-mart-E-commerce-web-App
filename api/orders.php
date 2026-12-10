<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$userId = requireAuth('Please login to view your orders');
$orderIdParam = $_GET['id'] ?? null;

if ($orderIdParam !== null) {
    if (!is_numeric($orderIdParam) || (int)$orderIdParam <= 0) {
        jsonResponse(['error' => 'Invalid order ID'], 400);
    }
    $targetOrderId = (int)$orderIdParam;
} else {
    $targetOrderId = null;
}

try {
    $pdo = getDB();

    if ($targetOrderId !== null) {
        $stmt = $pdo->prepare("
            SELECT id, total_cents, status, razorpay_order_id, razorpay_payment_id, created_at
            FROM orders
            WHERE id = :id AND user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute([':id' => $targetOrderId, ':user_id' => $userId]);
        $orderRows = $stmt->fetchAll();

        if (empty($orderRows)) {
            jsonResponse(['error' => 'Order not found'], 404);
        }
    } else {
        $stmt = $pdo->prepare("
            SELECT id, total_cents, status, razorpay_order_id, razorpay_payment_id, created_at
            FROM orders
            WHERE user_id = :user_id
            ORDER BY created_at DESC, id DESC
        ");
        $stmt->execute([':user_id' => $userId]);
        $orderRows = $stmt->fetchAll();
    }

    $itemsByOrder = [];
    if (!empty($orderRows)) {
        $orderIds = array_map(static fn(array $row): int => (int)$row['id'], $orderRows);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

        $itemStmt = $pdo->prepare("
            SELECT oi.id, oi.order_id, oi.product_id, oi.qty, oi.unit_price_cents,
                   p.title, p.brand, p.category, p.img_url
            FROM order_items oi
            JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id IN ({$placeholders})
            ORDER BY oi.id ASC
        ");
        $itemStmt->execute($orderIds);

        foreach ($itemStmt->fetchAll() as $item) {
            $oid = (int)$item['order_id'];
            $qty = (int)$item['qty'];
            $unitCents = (int)$item['unit_price_cents'];
            $itemsByOrder[$oid][] = [
                'id' => (int)$item['id'],
                'product_id' => (int)$item['product_id'],
                'title' => $item['title'],
                'brand' => $item['brand'],
                'category' => $item['category'],
                'img_url' => $item['img_url'],
                'qty' => $qty,
                'unit_price_cents' => $unitCents,
                'line_total_cents' => $qty * $unitCents,
            ];
        }
    }

    $orders = array_map(static function (array $row) use ($itemsByOrder): array {
        $oid = (int)$row['id'];
        return [
            'id' => $oid,
            'total_cents' => (int)$row['total_cents'],
            'currency' => 'INR',
            'status' => $row['status'],
            'razorpay_order_id' => $row['razorpay_order_id'],
            'razorpay_payment_id' => $row['razorpay_payment_id'],
            'created_at' => $row['created_at'],
            'items' => $itemsByOrder[$oid] ?? [],
        ];
    }, $orderRows);

    if ($targetOrderId !== null) {
        jsonResponse([
            'ok' => true,
            'csrf_token' => csrfToken(),
            'order' => $orders[0],
        ]);
    }

    jsonResponse([
        'ok' => true,
        'csrf_token' => csrfToken(),
        'orders' => $orders,
        'order_count' => count($orders),
    ]);
} catch (Throwable $e) {
    logAndError('orders.get', $e, 'Unable to load orders');
}
