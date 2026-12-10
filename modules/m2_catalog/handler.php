<?php
declare(strict_types=1);

$method = strtoupper(http_method());
$rest = trim((string) ($GLOBALS['__route']['rest'] ?? ''), '/');
$segments = $rest === '' ? [] : explode('/', $rest);

if ($method !== 'GET') {
    send_error(405, 'METHOD_NOT_ALLOWED');
}

$pdo = db();

if ($segments === ['categories']) {
    $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC');
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
        ];
    }

    send_json(200, ['data' => $items]);
}

if ($segments === ['products']) {
    $conditions = [];
    $params = [];

    if (isset($_GET['category_id']) && $_GET['category_id'] !== '') {
        $categoryId = param_id((string) $_GET['category_id']);
        if ($categoryId === null) {
            send_json(200, ['data' => []]);
        }
        $conditions[] = 'category_id = ?';
        $params[] = $categoryId;
    }

    if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
        $needle = '%' . strtolower(trim((string) $_GET['q'])) . '%';
        $conditions[] = 'LOWER(name) LIKE ?';
        $params[] = $needle;
    }

    $sql = 'SELECT id, category_id, name, price, stock FROM products';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'id' => (int) $row['id'],
            'category_id' => (int) $row['category_id'],
            'name' => (string) $row['name'],
            'price' => (float) $row['price'],
            'stock' => (int) $row['stock'],
        ];
    }

    send_json(200, ['data' => $items]);
}

if (count($segments) === 2 && $segments[0] === 'products') {
    $productId = param_id($segments[1]);
    if ($productId === null) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $row = $stmt->fetch();

    if (!$row) {
        send_error(404, 'NOT_FOUND');
    }

    send_json(200, [
        'id' => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name' => (string) $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ]);
}

send_error(404, 'NOT_FOUND');