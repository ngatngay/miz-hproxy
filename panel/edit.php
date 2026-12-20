<?php

require __DIR__ . '/_init.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$domain = $id > 0 ? get_domain($id) : null;

if ($domain === null) {
    $title = 'Sửa cấu hình';
    require __DIR__ . '/_header.php';

    echo '<header>';
    echo '<h1>Sửa cấu hình</h1>';
    echo '<a class="btn" data-variant="outline" href="index.php">Quay lại</a>';
    echo '</header>';
    echo '<div class="alert" data-type="danger" role="alert">Không tìm thấy domain.</div>';

    require __DIR__ . '/_footer.php';
    exit;
}

require __DIR__ . '/_domain_form.php';
