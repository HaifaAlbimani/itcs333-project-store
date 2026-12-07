<?php
declare(strict_types=1);

// قراءة نوع الطلب والمسار
// Read request method and route
$method = http_method();
$rest = $GLOBALS['__route']['rest'] ?? '';
$pdo = db();


// التحقق من أن المستخدم أدمن
// Check if the user is an admin
function m5_require_admin(PDO $pdo): int
{
    if (!isset($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || (int)$user['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }

    return (int)$_SESSION['user_id'];
}


// التحقق من بيانات المنتج
// Validate product data
function m5_validate_product(PDO $pdo, array $body): array
{
    $fields = [];

    if (!isset($body['name']) || trim($body['name']) === '') {
        $fields['name'] = 'required';
    }

    if (!isset($body['price']) || !is_numeric($body['price']) || $body['price'] < 0) {
        $fields['price'] = 'invalid';
    }

    // التحقق من المخزون فقط إذا تم إرساله (والقيمة الافتراضية 0 عند عدم إرساله)
    // Validate stock only when provided (defaults to 0 when omitted)
    if (array_key_exists('stock', $body) && $body['stock'] !== null) {
        if (!is_numeric($body['stock']) || $body['stock'] < 0 || (int)$body['stock'] != $body['stock']) {
            $fields['stock'] = 'invalid';
        }
    }

    if (!isset($body['category_id']) || !is_numeric($body['category_id']) ||
        (int)$body['category_id'] <= 0 || (int)$body['category_id'] != $body['category_id']) {
        $fields['category_id'] = 'invalid';
    } else {
        // التأكد من وجود التصنيف
        // Check that the category exists
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([(int)$body['category_id']]);

        if (!$stmt->fetch()) {
            $fields['category_id'] = 'not_found';
        }
    }

    return $fields;
}


// التحقق من صلاحية الأدمن
// Check admin permission
$admin_id = m5_require_admin($pdo);


// تنفيذ العملية حسب نوع الطلب
// Handle request based on method
switch ($method) {

    // إضافة منتج
    // Create product
    case 'POST':

        if ($rest === '/products') {
            $body = json_body();

            $fields = m5_validate_product($pdo, $body);

            if (!empty($fields)) {
                send_error(422, 'VALIDATION', ['fields' => $fields]);
            }

            // اعتماد 0 كقيمة افتراضية للمخزون إذا لم يُرسل
            // Default stock to 0 when omitted
            $stock = (isset($body['stock']) && $body['stock'] !== null) ? (int)$body['stock'] : 0;

            $id = db_insert_and_get_id($pdo, 'products', [
                'category_id' => (int)$body['category_id'],
                'name' => trim($body['name']),
                'price' => (float)$body['price'],
                'stock' => $stock
            ]);

            // تسجيل العملية
            // Log the operation
            $stmt = $pdo->prepare('INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)');
            $stmt->execute([$admin_id, 'CREATE_PRODUCT', gmdate('c')]);

            send_json(201, [
                'id' => $id,
                'category_id' => (int)$body['category_id'],
                'name' => trim($body['name']),
                'price' => (float)$body['price'],
                'stock' => $stock
            ]);
        }

        send_error(404, 'NOT_FOUND');


    // تعديل منتج
    // Update product
    case 'PUT':

        if (preg_match('#^/products/([0-9]+)$#', $rest, $matches)) {
            $id = (int)$matches[1];

            // التأكد من وجود المنتج
            // Check that the product exists
            $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                send_error(404, 'NOT_FOUND');
            }

            $body = json_body();
            $fields = m5_validate_product($pdo, $body);

            if (!empty($fields)) {
                send_error(422, 'VALIDATION', ['fields' => $fields]);
            }

            // اعتماد 0 كقيمة افتراضية للمخزون إذا لم يُرسل
            // Default stock to 0 when omitted
            $stock = (isset($body['stock']) && $body['stock'] !== null) ? (int)$body['stock'] : 0;

            // تحديث بيانات المنتج
            // Update product information
            $stmt = $pdo->prepare(
                'UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?'
            );

            $stmt->execute([
                (int)$body['category_id'],
                trim($body['name']),
                (float)$body['price'],
                $stock,
                $id
            ]);

            // تسجيل العملية
            // Log the operation
            $stmt = $pdo->prepare('INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)');
            $stmt->execute([$admin_id, 'UPDATE_PRODUCT', gmdate('c')]);

            send_json(200, [
                'id' => $id,
                'category_id' => (int)$body['category_id'],
                'name' => trim($body['name']),
                'price' => (float)$body['price'],
                'stock' => $stock
            ]);
        }

        send_error(404, 'NOT_FOUND');


    // حذف منتج
    // Delete product
    case 'DELETE':

        if (preg_match('#^/products/([0-9]+)$#', $rest, $matches)) {
            $id = (int)$matches[1];

            // حذف المنتج مع التعامل مع قيد الربط الخارجي إن وُجد
            // Delete product and handle foreign key constraint conflicts if present
            try {
                $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
                $stmt->execute([$id]);
            } catch (PDOException $e) {
                if (str_contains(strtolower($e->getMessage()), 'constraint') || $e->getCode() === '23000') {
                    send_error(409, 'CONFLICT');
                }
                throw $e;
            }

            if ($stmt->rowCount() === 0) {
                send_error(404, 'NOT_FOUND');
            }

            // تسجيل العملية
            // Log the operation
            $stmt = $pdo->prepare('INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)');
            $stmt->execute([$admin_id, 'DELETE_PRODUCT', gmdate('c')]);

            send_json(200, ['deleted' => true]);
        }

        send_error(404, 'NOT_FOUND');


    // عرض تقرير المبيعات
    // Get sales report
    case 'GET':

        if ($rest === '/reports/sales') {
            // جلب المبيعات
            // Get sales data
            $stmt = $pdo->prepare('SELECT order_id, user_id, total, created_at FROM v_sales');
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = [];
            $revenue = 0.0;

            // تجهيز البيانات وحساب الإيرادات
            // Prepare data and calculate revenue
            foreach ($rows as $row) {
                $data[] = [
                    'order_id' => (int)$row['order_id'],
                    'user_id' => (int)$row['user_id'],
                    'total' => (float)$row['total'],
                    'created_at' => $row['created_at']
                ];

                $revenue += (float)$row['total'];
            }

            // تقريب إجمالي الإيرادات إلى منزلتين عشريتين
            // Round total revenue to two decimal places
            $revenue = round($revenue, 2);

            // تسجيل العملية
            // Log the operation
            $stmt = $pdo->prepare('INSERT INTO admin_log (admin_id, action, created_at) VALUES (?, ?, ?)');
            $stmt->execute([$admin_id, 'VIEW_SALES_REPORT', gmdate('c')]);

            send_json(200, [
                'data' => $data,
                'revenue' => $revenue
            ]);
        }

        send_error(404, 'NOT_FOUND');


    // مسار أو طريقة غير مدعومة
    // Unsupported route or method
    default:
        send_error(404, 'NOT_FOUND');
}