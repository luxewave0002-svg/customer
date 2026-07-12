<?php
require_once __DIR__ . '/db.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

$photoId = (int)($_POST['photo_id'] ?? 0);
$customerId = (int)($_POST['customer_id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM photos WHERE id=? AND customer_id=?');
$stmt->execute([$photoId, $customerId]);
$photo = $stmt->fetch();

if ($photo) {
    $path = CRM_UPLOAD_DIR . '/' . basename($photo['filename']);
    if (is_file($path)) {
        @unlink($path);
    }
    db()->prepare('DELETE FROM photos WHERE id=?')->execute([$photoId]);
}

redirect('customer_edit.php?id=' . $customerId . '#photos');
