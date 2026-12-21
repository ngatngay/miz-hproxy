<?php

require __DIR__ . '/_init.php';

$errors = [];
$changed = null;

$max_keepalive = 2147483; // HAProxy giới hạn timeout ở 2147483647 ms.
$keepalive = get_setting('client_keepalive_timeout');
$using_default_password = password_verify(MIZ_ADMIN_PASSWORD, (string) get_setting('password', ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old_keepalive = $keepalive;
    $keepalive = $_POST['client_keepalive_timeout'] ?? '';
    $keepalive = is_string($keepalive) ? trim($keepalive) : '';
    $new_password = (string) ($_POST['password'] ?? '');

    if (!ctype_digit($keepalive) || (int) $keepalive > $max_keepalive) {
        $errors[] = "Keepalive phải là số nguyên từ 0 đến {$max_keepalive} giây.";
    }

    if ($new_password !== '' && strlen($new_password) < 6) {
        $errors[] = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
    }

    if ($errors === []) {
        $changed = false;

        $keepalive = (string) (int) $keepalive;
        if ($keepalive !== $old_keepalive) {
            set_setting('client_keepalive_timeout', $keepalive);
            $changed = true;
        }

        if ($new_password !== '') {
            set_setting('password', password_hash($new_password, PASSWORD_DEFAULT));
            $using_default_password = false;
            $changed = true;
        }

        if ($changed) {
            setting_updated();
        }
    }
}

$updated = (string) get_setting('date_updated', '');
$updated_at = is_numeric($updated) ? date('Y-m-d H:i:s', (int) $updated) : '-';

$title = 'Settings';
require __DIR__ . '/_header.php';

echo '<h1>Settings</h1>';

if ($changed === true) {
    echo '<div class="alert success" role="alert">Đã lưu cài đặt.</div>';
} elseif ($changed === false) {
    echo '<div class="alert" role="alert">Không có thay đổi.</div>';
}

if ($errors !== []) {
    echo '<div class="alert danger" role="alert">';
    echo '<ul>';
    foreach ($errors as $error) {
        echo '<li>' . e($error) . '</li>';
    }
    echo '</ul>';
    echo '</div>';
}

if ($using_default_password) {
    echo '<div class="alert warning">Bạn đang dùng mật khẩu mặc định, hãy đổi mật khẩu bên dưới.</div>';
}

echo '<form method="post" action="setting.php" autocomplete="off">';
echo '<label>Client keepalive timeout (giây)';
echo '<input type="number" name="client_keepalive_timeout" min="0" max="' . $max_keepalive . '" step="1"'
    . ' value="' . e($keepalive) . '" required></label>';
echo '<label>Mật khẩu mới';
echo '<input type="password" name="password" autocomplete="new-password" placeholder="Để trống nếu không đổi"></label>';
echo '<button>Lưu</button>';
echo '</form>';
echo '<section class="setting-info">';
echo '<h2>Thông tin</h2>';
echo '<dl>';
echo '<dt>Cập nhật gần nhất</dt>';
echo '<dd>' . e($updated_at) . '</dd>';
echo '<dt>Queue</dt>';
echo '<dd>Tự động generate config mỗi 5 giây khi có thay đổi.</dd>';
echo '</dl>';
echo '</section>';

require __DIR__ . '/_footer.php';
