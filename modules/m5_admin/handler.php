<?php
declare(strict_types=1);

// قراءة نوع الطلب والمسار
// Read request method and route
$method = http_method();
$rest = $GLOBALS['__route']['rest'] ?? '';
$pdo = db();


// التحقق من أن المستخدم أدمن، وإلا 403
// Check that the user is an admin, otherwise 403
function m5_require_admin(PDO $pdo): int
{
    $user_id = 0;
    if (isset($_SESSION['user_id'])) {
        $user_id = (int) $_SESSION['user_id'];
    }

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || (int) $row['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }

    return $user_id;
}


// تسجيل العملية في جدول admin_log
// Save the operation in the admin_log table
function m5_log(PDO $pdo, int $admin_id, string $action): void
{
    $stmt = $pdo->prepare('INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)');
    $stmt->execute([$admin_id, $action, gmdate('Y-m-d\TH:i:s\Z')]);
}


// التحقق من بيانات المنتج (يرجع الحقول الغلط)
// Validate product data (returns the invalid fields)
function m5_validate_product(PDO $pdo, array $body): array
{
    $fields = [];

    // الاسم لازم يكون نص وغير فاضي
    // Name must be a non-empty string
    if (!isset($body['name']) || !is_string($body['name']) || trim($body['name']) === '') {
        $fields['name'] = 'required';
    }

    // السعر لازم يكون رقم وما يكون سالب
    // Price must be numeric and not negative
    if (!isset($body['price']) || !is_numeric($body['price']) || $body['price'] < 0) {
        $fields['price'] = 'invalid';
    }

    // المخزون اختياري: نتحقق منه فقط إذا انرسل
    // Stock is optional: check it only if it was sent
    if (isset($body['stock']) && (!is_numeric($body['stock']) || $body['stock'] < 0)) {
        $fields['stock'] = 'invalid';
    }

    // التصنيف لازم يكون رقم وموجود في جدول categories
    // Category must be numeric and exist in the categories table
    if (!isset($body['category_id']) || !is_numeric($body['category_id'])) {
        $fields['category_id'] = 'required';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([(int) $body['category_id']]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $fields['category_id'] = 'not found';
        }
    }

    return $fields;
}


// كل المسارات تتطلب أدمن
// Every route requires an admin
$admin_id = m5_require_admin($pdo);


// POST /products : إضافة منتج
// POST /products : create a product
if ($method == 'POST' && $rest == '/products') {

    $body = json_body();

    $fields = m5_validate_product($pdo, $body);
    if (!empty($fields)) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    // المخزون الافتراضي 0 إذا ما انرسل
    // Default stock is 0 when it is not sent
    $stock = 0;
    if (isset($body['stock'])) {
        $stock = (int) $body['stock'];
    }

    $category_id = (int) $body['category_id'];
    $name = trim($body['name']);
    $price = (float) $body['price'];

    $id = db_insert_and_get_id($pdo, 'products', [
        'category_id' => $category_id,
        'name'        => $name,
        'price'       => $price,
        'stock'       => $stock,
    ]);

    m5_log($pdo, $admin_id, 'create_product:' . $id);

    send_json(201, [
        'id'          => $id,
        'category_id' => $category_id,
        'name'        => $name,
        'price'       => $price,
        'stock'       => $stock,
    ]);
}


// PUT /products/{id} : تعديل منتج
// PUT /products/{id} : update a product
else if ($method == 'PUT' && preg_match('#^/products/([0-9]+)$#', $rest, $matches)) {

    $id = (int) $matches[1];

    // التأكد من وجود المنتج وقراءة مخزونه الحالي
    // Check that the product exists and read its current stock
    $stmt = $pdo->prepare('SELECT stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
        send_error(404, 'NOT_FOUND');
    }

    $body = json_body();

    $fields = m5_validate_product($pdo, $body);
    if (!empty($fields)) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    // إذا ما انرسل المخزون نحتفظ بالقيمة القديمة
    // Keep the old stock when it is not sent
    $stock = (int) $current['stock'];
    if (isset($body['stock'])) {
        $stock = (int) $body['stock'];
    }

    $category_id = (int) $body['category_id'];
    $name = trim($body['name']);
    $price = (float) $body['price'];

    $stmt = $pdo->prepare('UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?');
    $stmt->execute([$category_id, $name, $price, $stock, $id]);

    m5_log($pdo, $admin_id, 'update_product:' . $id);

    send_json(200, [
        'id'          => $id,
        'category_id' => $category_id,
        'name'        => $name,
        'price'       => $price,
        'stock'       => $stock,
    ]);
}


// DELETE /products/{id} : حذف منتج
// DELETE /products/{id} : delete a product
else if ($method == 'DELETE' && preg_match('#^/products/([0-9]+)$#', $rest, $matches)) {

    $id = (int) $matches[1];

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);

    // إذا ما انحذف أي صف فالمنتج غير موجود
    // If no row was deleted, the product does not exist
    if ($stmt->rowCount() == 0) {
        send_error(404, 'NOT_FOUND');
    }

    m5_log($pdo, $admin_id, 'delete_product:' . $id);

    send_json(200, ['deleted' => true]);
}


// GET /reports/sales : تقرير المبيعات
// GET /reports/sales : sales report
else if ($method == 'GET' && $rest == '/reports/sales') {

    $stmt = $pdo->prepare('SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id');
    $stmt->execute();

    $data = [];
    $revenue = 0.0;

    // نجهز البيانات ونحسب الإيرادات
    // Prepare the data and calculate the revenue
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $data[] = [
            'order_id'   => (int) $row['order_id'],
            'user_id'    => (int) $row['user_id'],
            'total'      => (float) $row['total'],
            'created_at' => $row['created_at'],
        ];
        $revenue = $revenue + (float) $row['total'];
    }

    send_json(200, [
        'data'    => $data,
        'revenue' => round($revenue, 2),
    ]);
}


// أي مسار ثاني
// Any other route
else {
    send_error(404, 'NOT_FOUND');
}