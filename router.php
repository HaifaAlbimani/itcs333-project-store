<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (strpos($path, '/api/') === 0) {
    require __DIR__ . '/public/api.php';
    return true;
}
if ($path === '/public/cart-m3/index.html') {
    require __DIR__ . '/public/cart-m3/cart.html';
    return true;
}

return false;
