<?php

if (!defined('MIZ_BOOTSTRAPPED')) {
    exit;
}

function normalize_domains(string $input): array
{
    $lines = preg_split('/\r\n|\r|\n/', $input) ?: [];
    $domains = [];

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '') {
            continue;
        }

        $line = strtolower($line);
        $domains[$line] = $line;
    }

    return array_values($domains);
}

function is_valid_domain(string $domain): bool
{
    $host = $domain;

    if (str_starts_with($host, '*.')) {
        $host = substr($host, 2);
    }

    if ($host === '' || strlen($host) > 253) {
        return false;
    }

    return preg_match(
        '/^(?=.{1,253}$)(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))*$/',
        $host
    ) === 1;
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
$saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
            $names = normalize_domains($values['domains']);

            if ($names === []) {
                $errors[] = 'Vui lòng nhập ít nhất một domain.';
            }

            foreach ($names as $name) {
                if (!is_valid_domain($name)) {
                    $errors[] = 'Domain không hợp lệ: ' . $name;
                }
            }
        }

        $to = $values['to'];

        if ($type === 'static') {
            if (str_contains($to, '..') || !preg_match('#^/[A-Za-z0-9._/-]*$#D', $to)) {
                $errors[] = 'Đường dẫn tĩnh không hợp lệ.';
            }
        } else {
            $pattern = match ($type) {
                'proxy' => '#^https?://([a-z0-9.-]+):([0-9]{1,5})$#iD',
                'stream' => '#^([a-z0-9.-]+):([0-9]{1,5})$#iD',
            };

            if (!preg_match($pattern, $to, $parts) || !is_valid_domain(strtolower($parts[1]))) {
                $errors[] = $type === 'proxy'
                    ? 'Proxy cần URL dạng http(s)://host:port.'
                    : 'Stream cần địa chỉ dạng host:port.';
            } elseif ((int) $parts[2] < 1 || (int) $parts[2] > 65535) {
                $errors[] = 'Cổng đích phải từ 1 đến 65535.';
            }
        }
    }

    if ($errors === []) {
        // Giữ các tùy chọn mở rộng khi sửa cùng loại cấu hình.
        $data = $editing && $domain['type'] === $type ? $domain['data'] : [];
        $data['to'] = $values['to'];

        // Giữ quyền ghi từ lúc kiểm tra trùng đến khi lưu xong.
        db()->exec('BEGIN IMMEDIATE');
        try {
            $error = null;

            if ($type === 'stream') {
                $listen = $values['listen'];
                $port = (int) $listen;
                $data['listen'] = $port;

                if (!preg_match('/^[1-9][0-9]{0,4}$/D', $listen) || $port > 65535) {
                    $error = 'Cổng lắng nghe phải từ 1 đến 65535.';
                } elseif (in_array($port, [80, 443, 2087, 18080, 18081, 18082, 19869], true)) {
                    $error = 'Cổng này được dành cho dịch vụ của Miz HProxy.';
                } elseif ($status === 'on') {
                    $stmt = db()->prepare('SELECT id, data FROM domains WHERE type = :type AND status = :status');
                    $stmt->execute([':type' => 'stream', ':status' => 'on']);

                    foreach ($stmt as $row) {
                        if ((int) $row['id'] !== $id && json_decode($row['data'], true)['listen'] === $port) {
                            $error = 'Cổng lắng nghe đã được dùng bởi stream #' . $row['id'] . '.';
                            break;
                        }
                    }
                }
            } else {
                // Mỗi tên được lưu giữa hai ký tự LF, kể cả tên đầu và cuối.
                $stmt = db()->prepare(
                    'SELECT id FROM domains
                     WHERE id IS NOT :id AND domains LIKE :domain
                     LIMIT 1'
                );

                foreach ($names as $name) {
                    $stmt->execute([':id' => $id, ':domain' => "%\n{$name}\n%"]);
                    $owner = $stmt->fetchColumn();
                    if ($owner !== false) {
                        $error = "Tên miền {$name} đã có trong cấu hình #{$owner}.";
                        break;
                    }
                }
            }

            unset($stmt);

            if ($error === null) {
                $now = time();
                $params = [
                    ':domains' => $names === [] ? '' : "\n" . implode("\n", $names) . "\n",
                    ':status' => $status,
                    ':type' => $type,
                    ':data' => json_encode($data),
                    ':date_updated' => $now,
                ];

                if ($id === null) {
                    $sql = 'INSERT INTO domains (domains, status, type, data, date_created, date_updated)
                            VALUES (:domains, :status, :type, :data, :date_created, :date_updated)';
                    $params[':date_created'] = $now;
                } else {
                    $sql = 'UPDATE domains SET domains = :domains, status = :status, type = :type,
                            data = :data, date_updated = :date_updated WHERE id = :id';
                    $params[':id'] = $id;
                }

                db()->prepare($sql)->execute($params);
                setting_set_update(1);
                $saved = true;
            } else {
                $errors[] = $error;
            }
        } finally {
            db()->exec($saved ? 'COMMIT' : 'ROLLBACK');
        }
    }
}

$title = $editing ? "Sửa cấu hình #{$id}" : 'Thêm cấu hình';
$action = $editing ? "domain-edit.php?id={$id}" : 'domain-add.php';
require __DIR__ . '/_header.php';

echo '<header>';
echo '<h1>' . e($title) . '</h1>';
echo '<a href="index.php">Quay lại</a>';
echo '</header>';

if ($saved) {
    echo '<div class="alert success" role="alert">' . ($editing ? "Đã cập nhật cấu hình #{$id}." : 'Đã thêm cấu hình.') . '</div>';
}

if ($errors !== []) {
    echo '<div class="alert danger" role="alert"><ul>';
    foreach ($errors as $error) {
        echo '<li>' . e($error) . '</li>';
    }
    echo '</ul></div>';
}

echo '<form method="post" id="domain-form" action="' . e($action) . '">';
echo '<label>Trạng thái';
echo '<select name="status">';
echo '<option value="on"' . ($values['status'] === 'on' ? ' selected' : '') . '>Bật</option>';
echo '<option value="off"' . ($values['status'] === 'off' ? ' selected' : '') . '>Tắt</option>';
echo '</select></label>';

echo '<label>Loại cấu hình';
echo '<select name="type">';
foreach ($types as $type => $example) {
    $selected = $values['type'] === $type ? ' selected' : '';
    echo '<option value="' . $type . '" data-example="' . e($example) . '"' . $selected . '>' . $type . '</option>';
}
echo '</select></label>';

echo '<label data-http>Domain';
echo '<textarea name="domains" rows="8">' . e($values['domains']) . '</textarea></label>';
echo '<small data-http>Mỗi dòng một tên miền. Hỗ trợ wildcard dạng <code>*.example.com</code>.</small>';
echo '<label data-tcp>Cổng lắng nghe TCP';
echo '<input type="number" name="listen" min="1" max="65535" value="' . e($values['listen']) . '"></label>';
echo '<small data-tcp>HAProxy lắng nghe trên mọi địa chỉ của máy chủ. Stream không dùng tên miền.</small>';

echo '<label>Đích';
echo '<input name="to" value="' . e($values['to']) . '" required></label>';
echo '<small data-for="proxy">Proxy dùng URL có cổng, ví dụ <code>https://example.com:443</code>.</small>';
echo '<small data-for="static">Đường dẫn <code>/static</code> tương ứng với <code>/home/www/static</code>.</small>';
echo '<small data-for="stream">Stream dùng địa chỉ TCP dạng <code>host:port</code>.</small>';
echo '<button>' . ($editing ? 'Lưu' : 'Thêm') . '</button>';
echo '</form>';

require __DIR__ . '/_footer.php';
