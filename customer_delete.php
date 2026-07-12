<?php
require_once __DIR__ . '/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

$id = (int)($_POST['id'] ?? 0);
$customer = find_customer($id);
if ($customer) {
    // 写真ファイルの実体を削除
    $st = db()->prepare('SELECT filename FROM photos WHERE customer_id=?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $ph) {
        $path = CRM_UPLOAD_DIR . '/' . basename($ph['filename']);
        if (is_file($path)) @unlink($path);
    }
    // CASCADE で locations/contracts/photos/payments も削除される
    db()->prepare('DELETE FROM customers WHERE id=?')->execute([$id]);
    flash_set('顧客「' . $customer['name'] . '」を削除しました。');
}
redirect('index.php');
