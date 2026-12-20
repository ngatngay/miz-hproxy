<?php

require __DIR__ . '/_init.php';

$id = (int) ($_GET['id'] ?? 0);
$domain = $id > 0 ? get_domain($id) : null;

if ($domain !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = db()->prepare('DELETE FROM domains WHERE id = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0) {
        touch_updated();
        redirect('index.php');
    }

    $domain = null;
}

$title = 'Xóa cấu hình';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>Xóa cấu hình</h1>';
echo '<a class="btn" data-variant="outline" href="index.php">Quay lại</a>';
echo '</header>';

if ($domain === null) {
    echo '<div class="alert" data-type="danger" role="alert">Không tìm thấy domain để xóa.</div>';
} else {
    echo '<div class="alert" data-type="warning">Bạn có chắc muốn xóa cấu hình này?</div>';
    echo '<article class="card">';
    echo '<p>';
    echo '<span class="pill" data-kind="type">' . e($domain['type']) . '</span>';

    if ($domain['type'] === 'stream') {
        echo '<span class="pill" data-kind="domain">TCP :' . e($domain['data']['listen']) . '</span>';
    } else {
        foreach ($domain['domains'] as $name) {
            echo '<span class="pill" data-kind="domain">' . e($name) . '</span>';
        }
    }

    echo '</p>';
    echo '<footer>';
    echo '<form method="post" action="domain-delete.php?id=' . $id . '">';
    echo '<button class="btn" data-variant="outline-danger" type="submit">Xóa</button>';
    echo '</form>';
    echo '</footer>';
    echo '</article>';
}

require __DIR__ . '/_footer.php';
