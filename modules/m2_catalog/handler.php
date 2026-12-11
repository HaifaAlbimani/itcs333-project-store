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

switch ($rest) {

    case '/products':
        $stmt = $pdo->prepare("SELECT id, category_id, name, price, stock FROM products WHERE (? = '' OR category_id = ?) AND name LIKE ? ORDER BY id");
        $stmt->execute([$_GET['category_id'] ?? '', $_GET['category_id'] ?? '', '%' . trim($_GET['q'] ?? '') . '%']);
        send_json(200, ['data' => $stmt->fetchAll()]);
        break;

    case '/categories':
        $stmt = $pdo->prepare("SELECT id, name FROM categories ORDER BY id");
        $stmt->execute();
        send_json(200, ['data' => $stmt->fetchAll()]);
        break;

    default:
        if (!preg_match('#^/products/([0-9]+)$#', $rest, $match)) {
            send_error(404, 'NOT_FOUND');
        }
        $stmt = $pdo->prepare("SELECT id, category_id, name, price, stock FROM products WHERE id = ?");
        $stmt->execute([$match[1]]);
        $row = $stmt->fetch();

        if (!$row) {
            send_error(404, 'NOT_FOUND');
        }
        send_json(200, $row);
        break;
}

send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm2_catalog', 'rest' => $rest]);
