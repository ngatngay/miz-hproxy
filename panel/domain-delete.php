<?php

require dirname(__DIR__) . '/miz.php';

$id = (int) ($_GET['id'] ?? 0);
$domain = $id > 0 ? get_domain($id) : null;

if ($domain !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = db()->prepare('DELETE FROM domains WHERE id = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0) {
        setting_set_update(1);
        header('Location: index.php');
        exit;
    }

    $domain = null;
}

$title = 'Xóa cấu hình';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>Xóa cấu hình</h1>';
echo '<a href="index.php">Quay lại</a>';
echo '</header>';

if ($domain === null) {
    echo '<div class="alert danger" role="alert">Không tìm thấy domain để xóa.</div>';
} else {
    echo '<div class="alert warning">Bạn có chắc muốn xóa cấu hình này?</div>';
    $status = $domain['status'];

    echo '<article class="domain-item">';
    echo '<p class="domain-names">';

    if ($domain['type'] === 'stream') {
        echo '<span>TCP :' . e($domain['data']['listen']) . '</span>';
    } else {
        foreach ($domain['domains'] as $name) {
            echo '<span>' . e($name) . '</span>';
        }
    }

    echo '</p>';
    echo '<p class="domain-meta">';
    echo '<span class="status-' . e($status) . '">' . ($status === 'on' ? 'Bật' : 'Tắt') . '</span>';
    echo ' &bull; ';
    echo '<span class="domain-type">' . e($domain['type']) . '</span>';
    echo '</p>';
    echo '<form method="post" action="domain-delete.php?id=' . $id . '">';
    echo '<button class="danger">Xóa</button>';
    echo '</form>';
    echo '</article>';
}

require __DIR__ . '/_footer.php';
