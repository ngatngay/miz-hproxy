<?php

require __DIR__ . '/_init.php';

$error = '';
$changed = null;

$max_keepalive = 2147483; // HAProxy giới hạn timeout ở 2147483647 ms.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keepalive = $_POST['client_keepalive_timeout'] ?? '';
    $keepalive = is_string($keepalive) ? trim($keepalive) : '';

    if (!ctype_digit($keepalive) || (int) $keepalive > $max_keepalive) {
        $error = "Keepalive phải là số nguyên từ 0 đến {$max_keepalive} giây.";
    } else {
        $keepalive = (int) $keepalive;
        $changed = $keepalive !== setting_get_client_keepalive();
        if ($changed) {
            setting_set_client_keepalive($keepalive);
            setting_set_update(1);
        }
    }
} else {
    $keepalive = setting_get_client_keepalive();
}

$title = 'Settings';
require __DIR__ . '/_header.php';

echo '<h1>Settings</h1>';

if ($changed === true) {
    echo '<div class="alert success" role="alert">Đã lưu cài đặt.</div>';
} elseif ($changed === false) {
    echo '<div class="alert" role="alert">Không có thay đổi.</div>';
}

if ($error !== '') {
    echo '<div class="alert danger" role="alert">' . e($error) . '</div>';
}

echo '<form method="post" action="setting.php" autocomplete="off">';
echo '<label>Client keepalive timeout (giây)';
echo '<input type="number" name="client_keepalive_timeout" min="0" max="' . $max_keepalive . '" step="1"'
    . ' value="' . e($keepalive) . '" required></label>';
echo '<button>Lưu</button>';
echo '</form>';
echo '<section class="setting-info">';
echo '<h2>Thông tin</h2>';
echo '<dl>';
echo '<dt>Chờ cập nhật cấu hình</dt>';
echo '<dd>' . (setting_has_update() ? 'Có' : 'Không') . '</dd>';
echo '<dt>Queue</dt>';
echo '<dd>Tự động generate config mỗi 5 giây khi có thay đổi.</dd>';
echo '<dt>Đổi mật khẩu admin</dt>';
echo '<dd>Chạy <code>miz-hproxy-passwd</code> với quyền root.</dd>';
echo '</dl>';
echo '</section>';

require __DIR__ . '/_footer.php';
