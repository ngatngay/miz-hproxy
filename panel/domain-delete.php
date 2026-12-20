<?php

require __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$id = (int) ($_POST['id'] ?? 0);
$deleted = false;

if ($id > 0) {
    $stmt = db()->prepare('DELETE FROM domains WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $deleted = $stmt->rowCount() > 0;
}

if ($deleted) {
    touch_updated();
}

$title = 'Xóa cấu hình';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>Xóa cấu hình</h1>';
echo '<a class="btn" data-variant="outline" href="index.php">Quay lại</a>';
echo '</header>';

if ($deleted) {
    echo '<div class="alert" data-type="success" role="alert">Đã xóa domain #' . $id . '.</div>';
} else {
    echo '<div class="alert" data-type="danger" role="alert">Không tìm thấy domain để xóa.</div>';
}

require __DIR__ . '/_footer.php';
