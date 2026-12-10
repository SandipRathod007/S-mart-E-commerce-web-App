<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? 'all');
$brand = trim($_GET['brand'] ?? '');
$maxPrice = isset($_GET['max_price']) && is_numeric($_GET['max_price']) ? (int)$_GET['max_price'] : 500000;
$minRating = isset($_GET['min_rating']) && is_numeric($_GET['min_rating']) ? (float)$_GET['min_rating'] : 0.0;
$sort = $_GET['sort'] ?? 'popularity';

$sql = "SELECT id, title, category, brand, price_cents, stock, rating, img_url, badge
        FROM products
        WHERE price_cents <= :max_price AND rating >= :min_rating";
$params = [
    ':max_price' => max(0, $maxPrice),
    ':min_rating' => max(0.0, min(5.0, $minRating)),
];

if ($category !== '' && strtolower($category) !== 'all') {
    $sql .= " AND LOWER(category) = LOWER(:category)";
    $params[':category'] = $category;
}

if ($brand !== '') {
    $sql .= " AND LOWER(brand) = LOWER(:brand)";
    $params[':brand'] = $brand;
}

if ($q !== '') {
    $sql .= " AND (LOWER(title) LIKE :q OR LOWER(brand) LIKE :q OR LOWER(category) LIKE :q)";
    $params[':q'] = '%' . strtolower($q) . '%';
}

$orderBy = match ($sort) {
    'priceAsc' => 'price_cents ASC, id ASC',
    'priceDesc' => 'price_cents DESC, id ASC',
    'ratingDesc' => 'rating DESC, id ASC',
    'newest' => 'id DESC',
    default => 'id ASC',
};
$sql .= " ORDER BY {$orderBy}";

try {
    $stmt = getDB()->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    jsonResponse([
        'ok' => true,
        'csrf_token' => csrfToken(),
        'products' => $products,
    ]);
} catch (Throwable $e) {
    logAndError('products.get', $e, 'Unable to load products');
}
