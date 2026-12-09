<?php
declare(strict_types=1);


/**
 * ITCS333 Project starter — m2_catalog handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */
$rest = $GLOBALS['__route']['rest'] ?? '';
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_error(405, 'METHOD_NOT_ALLOWED');
}

if ($rest === '/products') {
    $sql = "SELECT id, category_id, name, price, stock FROM products WHERE 1 = 1";
    $p = [];
    if (isset($_GET['category_id']) && $_GET['category_id'] !== '') {
        $sql .= " AND category_id = ?";
        $p[] = $_GET['category_id'];
    }
    if (isset($_GET['q']) && $_GET['q'] !== '') {
        $sql .= " AND name LIKE ?";
        $p[] = "%" . $_GET['q'] . "%";
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($p);
    $rows = $stmt->fetchAll();
    send_json(200, ['data' => $rows]);
}

if ($rest === '/categories') {
    $stmt = $pdo->prepare("SELECT id, name FROM categories");
    $stmt->execute();
    $rows = $stmt->fetchAll();
    send_json(200, ['data' => $rows]);
}

if (preg_match('#^/products/(\d+)$#', $rest, $m)) {
    $id = $m[1];
    $stmt = $pdo->prepare("SELECT id, category_id, name, price, stock FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        send_json(200, $row);
    }
}

send_error(404, 'NOT_FOUND');

send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm2_catalog', 'rest' => $rest]);