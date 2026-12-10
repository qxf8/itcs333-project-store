<?php
declare(strict_types=1);

/**
 * m4_orders handler. Endpoints are described in contracts/orders.md.
 * The routing context comes from public/api.php in $GLOBALS['__route'].
 */

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function orders_user_id()
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $_SESSION['user_id'];
}

function orders_now()
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function orders_is_admin($pdo, $uid)
{
    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    return $row !== false && (int) $row['is_admin'] === 1;
}

function orders_items($pdo, $orderId)
{
    $stmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price FROM order_items WHERE order_id = ? ORDER BY id'
    );
    $stmt->execute([$orderId]);

    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[] = [
            'product_id' => (int) $row['product_id'],
            'qty' => (int) $row['qty'],
            'unit_price' => (float) $row['unit_price'],
        ];
    }
    return $items;
}

function orders_shape($pdo, $order)
{
    return [
        'id' => (int) $order['id'],
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => $order['created_at'],
        'items' => orders_items($pdo, (int) $order['id']),
    ];
}

$uid = orders_user_id();

if ($method === 'POST' && $rest === '') {
    $stmt = $pdo->prepare(
        'SELECT c.product_id, c.qty, p.price, p.stock
         FROM cart_items c JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ? ORDER BY c.id'
    );
    $stmt->execute([$uid]);
    $lines = $stmt->fetchAll();

    if (count($lines) === 0) {
        send_error(400, 'CART_EMPTY');
    }

    $total = 0.0;
    foreach ($lines as $line) {
        if ((int) $line['qty'] > (int) $line['stock']) {
            send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => (int) $line['product_id']]);
        }
        $total = $total + (float) $line['price'] * (int) $line['qty'];
    }
    $total = round($total, 2);

    try {
        $pdo->beginTransaction();

        $orderId = db_insert_and_get_id($pdo, 'orders', [
            'user_id' => $uid,
            'total' => $total,
            'created_at' => orders_now(),
        ]);

        $addItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?, ?, ?, ?)'
        );
        $takeStock = $pdo->prepare(
            'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
        );

        foreach ($lines as $line) {
            $takeStock->execute([(int) $line['qty'], (int) $line['product_id'], (int) $line['qty']]);
            if ($takeStock->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => (int) $line['product_id']]);
            }
            $addItem->execute([$orderId, (int) $line['product_id'], (int) $line['qty'], (float) $line['price']]);
        }

        $clear = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $clear->execute([$uid]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        send_error(500, 'SERVER_ERROR');
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    send_json(201, orders_shape($pdo, $stmt->fetch()));
}

if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare('SELECT id, total, created_at FROM orders WHERE user_id = ? ORDER BY id');
    $stmt->execute([$uid]);

    $rows = [];
    foreach ($stmt->fetchAll() as $order) {
        $rows[] = [
            'id' => (int) $order['id'],
            'total' => (float) $order['total'],
            'created_at' => $order['created_at'],
        ];
    }
    send_json(200, ['data' => $rows]);
}

if ($method === 'GET') {
    $orderId = param_id(trim($rest, '/'));
    if ($orderId === null) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if ($order === false) {
        send_error(404, 'NOT_FOUND');
    }

    if ((int) $order['user_id'] !== $uid && !orders_is_admin($pdo, $uid)) {
        send_error(403, 'FORBIDDEN');
    }
    send_json(200, orders_shape($pdo, $order));
}

send_error(404, 'NOT_FOUND');