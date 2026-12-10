<?php
declare(strict_types=1);

/**
 * M4 Orders / Checkout — implementation of contracts/orders.md.
 * The module reads the current user's cart and writes orders/order_items.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function m4_require_user(): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $_SESSION['user_id'];
}

function m4_now(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function m4_order_with_items(PDO $pdo, array $order): array
{
    $stmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price
         FROM order_items
         WHERE order_id = ?
         ORDER BY id'
    );
    $stmt->execute([(int) $order['id']]);

    $items = [];
    foreach ($stmt->fetchAll() as $item) {
        $items[] = [
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['unit_price'],
        ];
    }

    return [
        'id' => (int) $order['id'],
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => (string) $order['created_at'],
        'items' => $items,
    ];
}

switch (true) {
    // POST /api/orders — checkout.
    case $method === 'POST' && $rest === '':
    {
        $userId = m4_require_user();

        try {
            // All checkout changes succeed or fail together.
            $pdo->beginTransaction();

            $cartStmt = $pdo->prepare(
                'SELECT c.product_id, c.qty, p.price
                 FROM cart_items c
                 INNER JOIN products p ON p.id = c.product_id
                 WHERE c.user_id = ?
                 ORDER BY c.id'
            );
            $cartStmt->execute([$userId]);
            $lines = $cartStmt->fetchAll();

            if (!$lines) {
                $pdo->rollBack();
                send_error(400, 'CART_EMPTY');
            }

            $total = 0.0;
            $stockStmt = $pdo->prepare(
                'UPDATE products
                 SET stock = stock - ?
                 WHERE id = ? AND stock >= ?'
            );

            foreach ($lines as $line) {
                $qty = (int) $line['qty'];
                $productId = (int) $line['product_id'];

                // Conditional decrement prevents stock from becoming negative.
                $stockStmt->execute([$qty, $productId, $qty]);
                if ($stockStmt->rowCount() !== 1) {
                    $pdo->rollBack();
                    send_error(409, 'INSUFFICIENT_STOCK', [
                        'product_id' => $productId,
                    ]);
                }

                $total += (float) $line['price'] * $qty;
            }

            $total = round($total, 2);
            $createdAt = m4_now();

            $orderId = db_insert_and_get_id($pdo, 'orders', [
                'user_id' => $userId,
                'total' => $total,
                'created_at' => $createdAt,
            ]);

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, qty, unit_price)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $itemStmt->execute([
                    $orderId,
                    (int) $line['product_id'],
                    (int) $line['qty'],
                    (float) $line['price'],
                ]);
            }

            $clearStmt = $pdo->prepare(
                'DELETE FROM cart_items WHERE user_id = ?'
            );
            $clearStmt->execute([$userId]);

            $pdo->commit();

            send_json(201, m4_order_with_items($pdo, [
                'id' => $orderId,
                'user_id' => $userId,
                'total' => $total,
                'created_at' => $createdAt,
            ]));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // GET /api/orders — order history for the signed-in user.
    case $method === 'GET' && $rest === '':
    {
        $userId = m4_require_user();

        $stmt = $pdo->prepare(
            'SELECT id, total, created_at
             FROM orders
             WHERE user_id = ?
             ORDER BY id'
        );
        $stmt->execute([$userId]);

        $orders = [];
        foreach ($stmt->fetchAll() as $order) {
            $orders[] = [
                'id' => (int) $order['id'],
                'total' => (float) $order['total'],
                'created_at' => (string) $order['created_at'],
            ];
        }

        send_json(200, ['data' => $orders]);
    }

    // GET /api/orders/{id} — visible only to the owner or an admin.
    case $method === 'GET' && preg_match('#^/([1-9][0-9]*)$#', $rest, $matches):
    {
        $userId = m4_require_user();

        $stmt = $pdo->prepare(
            'SELECT id, user_id, total, created_at
             FROM orders
             WHERE id = ?'
        );
        $stmt->execute([(int) $matches[1]]);
        $order = $stmt->fetch();

        if (!$order) {
            send_error(404, 'NOT_FOUND');
        }

        $adminStmt = $pdo->prepare(
            'SELECT is_admin FROM users WHERE id = ?'
        );
        $adminStmt->execute([$userId]);
        $isAdmin = (int) ($adminStmt->fetchColumn() ?: 0) === 1;

        if ((int) $order['user_id'] !== $userId && !$isAdmin) {
            send_error(403, 'FORBIDDEN');
        }

        send_json(200, m4_order_with_items($pdo, $order));
    }

    default:
        send_error(404, 'NOT_FOUND');
}
