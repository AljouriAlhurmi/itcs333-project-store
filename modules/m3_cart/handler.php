<?php
declare(strict_types=1);

// Get the requested route and HTTP method.
$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();

// Check if the user is logged in.
if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$userId = (int) $_SESSION['user_id'];

// Connect to the database.
$pdo = db();

// GET: Display the shopping cart.
if ($method === 'GET' && $rest === '') {

    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON c.product_id = p.id
         WHERE c.user_id = ?
         ORDER BY c.id'
    );

    $stmt->execute([$userId]);

    $items = [];
    $total = 0;

    foreach ($stmt->fetchAll() as $row) {

        $qty = (int) $row['qty'];
        $price = (float) $row['price'];
        $subtotal = round($qty * $price, 2);

        $items[] = [
            'id' => (int) $row['id'],
            'product_id' => (int) $row['product_id'],
            'qty' => $qty,
            'unit_price' => $price,
            'subtotal' => $subtotal
        ];

        $total += $subtotal;
    }

    send_json(200, [
        'data' => $items,
        'total' => round($total, 2)
    ]);
}
// POST: Add a product to the cart.
if ($method === 'POST' && $rest === '') {

    $body = json_body();

    $productId = filter_var(
        $body['product_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $qty = filter_var(
        $body['qty'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$productId || $productId < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['product_id' => 'required']
        ]);
    }

    if (!$qty || $qty < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['qty' => 'must be >= 1']
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT id, price FROM products WHERE id = ?'
    );

    $stmt->execute([$productId]);

    $product = $stmt->fetch();

    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $id = db_insert_and_get_id($pdo, 'cart_items', [
        'user_id' => $userId,
        'product_id' => $productId,
        'qty' => $qty
    ]);

    $price = (float) $product['price'];

    send_json(201, [
        'id' => $id,
        'product_id' => $productId,
        'qty' => $qty,
        'unit_price' => $price,
        'subtotal' => round($price * $qty, 2)
    ]);
}

// PATCH: Update the quantity of a cart item.
if ($method === 'PATCH' &&
    preg_match('#^/(\d+)$#', $rest, $matches)) {

    $id = (int) $matches[1];

    $body = json_body();

    $qty = filter_var(
        $body['qty'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$qty || $qty < 1) {
        send_error(422, 'VALIDATION', [
            'fields' => ['qty' => 'must be >= 1']
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT c.product_id, p.price
         FROM cart_items c
         JOIN products p ON c.product_id = p.id
         WHERE c.id = ? AND c.user_id = ?'
    );

    $stmt->execute([$id, $userId]);

    $item = $stmt->fetch();

    if (!$item) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare(
        'UPDATE cart_items
         SET qty = ?
         WHERE id = ? AND user_id = ?'
    );

    $stmt->execute([$qty, $id, $userId]);

    $price = (float) $item['price'];

    send_json(200, [
        'id' => $id,
        'product_id' => (int) $item['product_id'],
        'qty' => $qty,
        'unit_price' => $price,
        'subtotal' => round($price * $qty, 2)
    ]);
}

// DELETE: Remove an item from the cart.
if ($method === 'DELETE' &&
    preg_match('#^/(\d+)$#', $rest, $matches)) {

    $id = (int) $matches[1];

    $stmt = $pdo->prepare(
        'DELETE FROM cart_items
         WHERE id = ? AND user_id = ?'
    );

    $stmt->execute([$id, $userId]);

    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }

    send_json(200, [
        'deleted' => true
    ]);
}

// Unknown endpoint.
send_error(404, 'NOT_FOUND');