<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m3_cart handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

$method = http_method();
$pdo = db();

function cart_user_id()
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $_SESSION['user_id'];
}

function cart_whole_number($value)
{
    return filter_var($value, FILTER_VALIDATE_INT);
}

function cart_line($id, $productId, $qty, $price)
{
    $unit = (float) $price;
    return [
        'id' => (int) $id,
        'product_id' => (int) $productId,
        'qty' => (int) $qty,
        'unit_price' => $unit,
        'subtotal' => round($unit * (int) $qty, 2),
    ];
}

$uid = cart_user_id();

if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ? ORDER BY c.id'
    );
    $stmt->execute([$uid]);

    $lines = [];
    $total = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $line = cart_line($row['id'], $row['product_id'], $row['qty'], $row['price']);
        $lines[] = $line;
        $total = $total + $line['subtotal'];
    }
    send_json(200, ['data' => $lines, 'total' => round($total, 2)]);
}

if ($method === 'POST' && $rest === '') {
    $body = json_body();
    $productId = isset($body['product_id']) ? cart_whole_number($body['product_id']) : false;
    $qty = isset($body['qty']) ? cart_whole_number($body['qty']) : false;

    $fields = [];
    if ($productId === false || $productId < 1) {
        $fields['product_id'] = 'required';
    }
    if ($qty === false || $qty < 1) {
        $fields['qty'] = 'must be >= 1';
    }
    if (count($fields) > 0) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stmt = $pdo->prepare('SELECT id, price FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if ($product === false) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $lineId = db_insert_and_get_id($pdo, 'cart_items', [
        'user_id' => $uid,
        'product_id' => $productId,
        'qty' => $qty,
    ]);
    send_json(201, cart_line($lineId, $productId, $qty, $product['price']));
}

$lineId = param_id(trim($rest, '/'));
if ($lineId === null) {
    send_error(404, 'NOT_FOUND');
}

if ($method === 'PATCH') {
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, p.price
         FROM cart_items c JOIN products p ON p.id = c.product_id
         WHERE c.id = ? AND c.user_id = ?'
    );
    $stmt->execute([$lineId, $uid]);
    $row = $stmt->fetch();
    if ($row === false) {
        send_error(404, 'NOT_FOUND');
    }

    $body = json_body();
    $qty = isset($body['qty']) ? cart_whole_number($body['qty']) : false;
    if ($qty === false || $qty < 1) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }

    $stmt = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ? AND user_id = ?');
    $stmt->execute([$qty, $lineId, $uid]);
    send_json(200, cart_line($row['id'], $row['product_id'], $qty, $row['price']));
}

if ($method === 'DELETE') {
    $stmt = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $stmt->execute([$lineId, $uid]);
    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }
    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');