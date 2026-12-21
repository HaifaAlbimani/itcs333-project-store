<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

// Helper: ensure the user is authenticated
function m4_require_user(): int
{
    if (empty($_SESSION['user_id'])) send_error(401, 'AUTH_REQUIRED');
    return (int) $_SESSION['user_id'];
}

// ---------------------------------------------------
// POST /api/orders  (checkout)
// ---------------------------------------------------
if ($method === 'POST' && $rest === '') {
    $userId = m4_require_user();

    // 1. Read the cart and combine duplicate products
    $stmt = $pdo->prepare(
        'SELECT c.product_id, SUM(c.qty) AS qty, p.price, p.stock, p.name
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ?
         GROUP BY c.product_id, p.price, p.stock, p.name'
    );
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll();

    // 2. If the cart is empty
    if (count($cartItems) === 0) {
        send_error(400, 'CART_EMPTY');
    }

    // 3. Check stock
    foreach ($cartItems as $item) {
        if ((int) $item['stock'] < (int) $item['qty']) {
            send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => (int) $item['product_id']]);
        }
    }

    // 4. Calculate the total
    $total = 0.0;
    foreach ($cartItems as $item) {
        $total += (float) $item['price'] * (int) $item['qty'];
    }
    $total = round($total, 2);

    // 5. Create the order
    $now = date('Y-m-d H:i:s');
    $orderId = db_insert_and_get_id($pdo, 'orders', [
        'user_id' => $userId,
        'total' => $total,
        'created_at' => $now,
    ]);

    // 6. Create order items + decrement stock
    foreach ($cartItems as $item) {
        db_insert_and_get_id($pdo, 'order_items', [
            'order_id' => $orderId,
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['price'],
        ]);

        $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')
            ->execute([(int) $item['qty'], (int) $item['product_id']]);
    }

    // 7. Clear the cart
    $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([$userId]);

    // 8. Build the response
    $itemsOut = [];
    foreach ($cartItems as $item) {
        $itemsOut[] = [
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['price'],
        ];
    }

    send_json(201, [
        'id' => $orderId,
        'user_id' => $userId,
        'total' => $total,
        'created_at' => $now,
        'items' => $itemsOut,
    ]);
}

// ---------------------------------------------------
// GET /api/orders  (order history)
// ---------------------------------------------------
if ($method === 'GET' && $rest === '') {
    $userId = m4_require_user();

    $stmt = $pdo->prepare(
        'SELECT id, total, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY id DESC'
    );
    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll();

    $out = [];
    foreach ($orders as $o) {
        $out[] = [
            'id' => (int) $o['id'],
            'total' => (float) $o['total'],
            'created_at' => $o['created_at'],
        ];
    }

    send_json(200, ['data' => $out]);
}

// ---------------------------------------------------
// GET /api/orders/{id}  (single order detail)
// ---------------------------------------------------
if ($method === 'GET' && preg_match('#^/(\d+)$#', $rest, $matches)) {
    $userId = m4_require_user();
    $orderId = (int) $matches[1];

    // 1. Fetch the order
    $stmt = $pdo->prepare('SELECT id, user_id, total, created_at FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        send_error(404, 'NOT_FOUND');
    }

    // 2. Only the owner or an admin can view it
    $isAdmin = !empty($_SESSION['is_admin']);
    if ((int) $order['user_id'] !== $userId && !$isAdmin) {
        send_error(403, 'FORBIDDEN');
    }

    // 3. Fetch order items
    $stmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price FROM order_items WHERE order_id = ? ORDER BY id'
    );
    $stmt->execute([$orderId]);
    $items = $stmt->fetchAll();

    $itemsOut = [];
    foreach ($items as $it) {
        $itemsOut[] = [
            'product_id' => (int) $it['product_id'],
            'qty' => (int) $it['qty'],
            'unit_price' => (float) $it['unit_price'],
        ];
    }

    send_json(200, [
        'id' => (int) $order['id'],
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => $order['created_at'],
        'items' => $itemsOut,
    ]);
}

// Fallback: any other path is a 404
send_error(404, 'NOT_FOUND');