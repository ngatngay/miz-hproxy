<?php

if (!defined('MIZ_BOOTSTRAPPED')) {
    exit;
}

$editing = $domain !== null;
$id = $editing ? (int) $domain['id'] : null;
$values = [
    'domains' => $editing ? implode("\n", $domain['domains']) : '',
    'status' => $editing ? $domain['status'] : 'on',
    'type' => $editing ? $domain['type'] : 'proxy',
    'to' => $editing ? $domain['data']['to'] : '',
    'listen' => $editing && $domain['type'] === 'stream' ? (string) $domain['data']['listen'] : '',
];
$types = [
    'proxy' => 'http://127.0.0.1:8080',
    'static' => '/static',
    'stream' => '127.0.0.1:3306',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    foreach (array_keys($values) as $key) {
        $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    $type = $values['type'];
    $status = $values['status'];
    $names = [];

    if (!in_array($status, ['on', 'off'], true)) {
        $errors[] = 'Trạng thái không hợp lệ.';
    }

    if (!isset($types[$type])) {
        $errors[] = 'Loại cấu hình không hợp lệ.';
    } else {
        if ($type !== 'stream') {
            [$names, $domain_errors] = validate_domains($values['domains']);
            $errors = array_merge($errors, $domain_errors);
        }

        $backend_error = validate_backend($type, $values['to']);
        if ($backend_error !== null) {
            $errors[] = $backend_error;
        }
    }

    if ($errors === []) {
        // Giữ các tùy chọn mở rộng khi sửa cùng loại cấu hình.
        $data = $editing && $domain['type'] === $type ? $domain['data'] : [];
        $data['to'] = $values['to'];

        // Giữ quyền ghi từ lúc kiểm tra trùng đến khi lưu xong.
        $saved = false;
        db()->exec('BEGIN IMMEDIATE');
        try {
            if ($type === 'stream') {
                $error = validate_stream_port($values['listen'], $status, $id);
                $data['listen'] = (int) $values['listen'];
            } else {
                $error = validate_unique_domains($names, $id);
            }

            if ($error === null) {
                save_domain($id, $names, $status, $type, $data);
                $saved = true;
            } else {
                $errors[] = $error;
            }
        } finally {
            db()->exec($saved ? 'COMMIT' : 'ROLLBACK');
        }

        if ($saved) {
            flash_set('success', $editing ? "Đã cập nhật cấu hình #{$id}." : 'Đã thêm cấu hình.');
            redirect('index.php');
        }
    }
}

$title = $editing ? "Sửa cấu hình #{$id}" : 'Thêm cấu hình';
$action = $editing ? "edit.php?id={$id}" : 'add.php';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>' . e($title) . '</h1>';
echo '<a class="btn" data-variant="outline" href="index.php">Quay lại</a>';
echo '</header>';

if ($errors !== []) {
    echo '<div class="alert" data-type="danger" role="alert"><ul>';
    foreach ($errors as $error) {
        echo '<li>' . e($error) . '</li>';
    }
    echo '</ul></div>';
}

echo '<section class="card">';
echo '<form method="post" id="domain-form" action="' . e($action) . '">';
echo csrf_field();
echo '<label for="status">Trạng thái</label>';
echo '<select id="status" name="status">';
echo '<option value="on"' . ($values['status'] === 'on' ? ' selected' : '') . '>Bật</option>';
echo '<option value="off"' . ($values['status'] === 'off' ? ' selected' : '') . '>Tắt</option>';
echo '</select>';

echo '<label for="type">Loại cấu hình</label>';
echo '<select id="type" name="type">';
foreach ($types as $type => $example) {
    $selected = $values['type'] === $type ? ' selected' : '';
    echo '<option value="' . $type . '" data-example="' . e($example) . '"' . $selected . '>' . $type . '</option>';
}
echo '</select>';

echo '<label for="domains" data-http>Domain</label>';
echo '<textarea id="domains" name="domains" rows="8" data-http>' . e($values['domains']) . '</textarea>';
echo '<small data-http>Mỗi dòng một tên miền. Hỗ trợ wildcard dạng <code>*.example.com</code>.</small>';
echo '<label for="listen" data-tcp>Cổng lắng nghe TCP</label>';
echo '<input type="number" id="listen" name="listen" min="1" max="65535" value="' . e($values['listen']) . '" data-tcp>';
echo '<small data-tcp>HAProxy lắng nghe trên mọi địa chỉ của máy chủ. Stream không dùng tên miền.</small>';

echo '<label for="to">Đích</label>';
echo '<input type="text" id="to" name="to" value="' . e($values['to']) . '" required>';
echo '<small data-for="proxy">Proxy dùng URL có cổng, ví dụ <code>https://example.com:443</code>.</small>';
echo '<small data-for="static">Đường dẫn <code>/static</code> tương ứng với <code>/home/www/static</code>.</small>';
echo '<small data-for="stream">Stream dùng địa chỉ TCP dạng <code>host:port</code>.</small>';
echo '<button class="btn" type="submit">' . ($editing ? 'Lưu' : 'Thêm') . '</button>';
echo '</form>';
echo '</section>';

require __DIR__ . '/_footer.php';
