<?php

require __DIR__ . '/_init.php';

$domains = get_domains();
$using_default_password = password_verify(MIZ_ADMIN_PASSWORD, (string) setting_get('password', ''));

$title = 'Domains';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>Domains</h1>';
echo '<a class="domain-add" href="domain-add.php">Thêm cấu hình</a>';
echo '</header>';

if ($using_default_password) {
    echo '<div class="alert warning">Bạn đang dùng mật khẩu mặc định. Hãy đổi mật khẩu tại <a href="setting.php">Settings</a>.</div>';
}

if ($domains === []) {
    echo '<p class="empty">Chưa có cấu hình nào.</p>';
} else {
    echo '<div class="domain-list">';
    foreach ($domains as $domain) {
        $record_id = (int) $domain['id'];
        $names = $domain['domains'];
        $status = $domain['status'];
        $stream = $domain['type'] === 'stream';

        echo '<article class="domain-item">';
        echo '<p class="domain-names">';

        if ($stream) {
            echo '<span>' . e('TCP :' . $domain['data']['listen']) . '</span>';
        } else {
            foreach ($names as $name) {
                $host = str_starts_with($name, '*.') ? substr($name, 2) : $name;
                echo '<a href="https://' . e($host) . '" target="_blank" rel="noopener noreferrer">' . e($name) . '</a>';
            }
        }

        echo '</p>';
        echo '<p class="domain-meta">';
        echo '<span class="status-' . e($status) . '">' . ($status === 'on' ? 'Bật' : 'Tắt') . '</span>';
        echo ' &bull; ';
        echo '<span class="domain-type">' . e($domain['type']) . '</span>';
        echo '</p>';
        echo '<div class="domain-action">';
        echo '<a href="domain-edit.php?id=' . $record_id . '">Sửa</a>';
        echo '<a class="danger" href="domain-delete.php?id=' . $record_id . '">Xóa</a>';
        echo '</div>';
        echo '</article>';
    }
    echo '</div>';
}

require __DIR__ . '/_footer.php';
