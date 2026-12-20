<?php

define('MIZ_ROOT', dirname(__DIR__));
define('MIZ_PANEL', __DIR__);
define('MIZ_DATA', MIZ_ROOT . '/data');
define('MIZ_DB', MIZ_DATA . '/data.db');
define('MIZ_QUEUE_LOG', MIZ_DATA . '/queue.log');
define('MIZ_TPL', MIZ_ROOT . '/template');
define('MIZ_ACME_HOME', MIZ_DATA . '/acme');
define(
    'MIZ_ACME_CMD',
    MIZ_ROOT . '/acme.sh'
    . ' --home ' . MIZ_ACME_HOME
    . ' --server letsencrypt'
    . ' --standalone'
    . ' --httpport 18082'
    . ' --keylength ec-384'
);
define('MIZ_BOOTSTRAPPED', true);

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . MIZ_DB, null, null, [
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    return $pdo;
}

function decode_domain(array $row): array
{
    $row['domains'] = normalize_domains($row['domains']);
    $row['data'] = json_decode($row['data'], true);

    return $row;
}

function get_domain(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM domains WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    return $row === false ? null : decode_domain($row);
}

function get_domains(): array
{
    return array_map('decode_domain', db()->query('SELECT * FROM domains ORDER BY id')->fetchAll());
}

function save_domain(?int $id, array $domains, string $status, string $type, array $data): void
{
    $now = time();
    $params = [
        ':domains' => $domains === [] ? '' : "\n" . implode("\n", $domains) . "\n",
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
    touch_updated();
}

function has_setting(string $key): bool
{
    $stmt = db()->prepare('SELECT 1 FROM settings WHERE "key" = :key LIMIT 1');
    $stmt->execute([':key' => $key]);

    return $stmt->fetchColumn() !== false;
}

function get_setting(string $key, $default = null)
{
    $stmt = db()->prepare('SELECT "value" FROM settings WHERE "key" = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $row = $stmt->fetch();

    if ($row === false) {
        return $default;
    }

    return $row['value'];
}

function set_setting(string $key, $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings ("key", "value") VALUES (:key, :value)
         ON CONFLICT("key") DO UPDATE SET "value" = excluded."value"'
    );
    $stmt->execute([
        ':key' => $key,
        ':value' => $value === null ? null : (string) $value,
    ]);
}

function touch_updated(): void
{
    set_setting('date_updated', sprintf('%.6F', microtime(true)));
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['_csrf'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        exit('CSRF token không hợp lệ.');
    }
}

function is_logged_in(): bool
{
    return !empty($_SESSION['miz_authenticated']);
}

function verify_password(string $password): bool
{
    $stored = (string) get_setting('password', '');

    if ($stored === '') {
        return false;
    }

    return password_verify($password, $stored);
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

function validate_domains(string $input): array
{
    $domains = normalize_domains($input);
    $errors = [];

    if ($domains === []) {
        $errors[] = 'Vui lòng nhập ít nhất một domain.';
    }

    foreach ($domains as $domain) {
        if (!is_valid_domain($domain)) {
            $errors[] = 'Domain không hợp lệ: ' . $domain;
        }
    }

    return [$domains, $errors];
}

function validate_unique_domains(array $domains, ?int $id): ?string
{
    // Mỗi tên được lưu giữa hai ký tự LF, kể cả tên đầu và cuối.
    $stmt = db()->prepare(
        'SELECT id FROM domains
         WHERE id IS NOT :id AND domains LIKE :domain
         LIMIT 1'
    );

    foreach ($domains as $domain) {
        $stmt->execute([':id' => $id, ':domain' => "%\n{$domain}\n%"]);
        $owner = $stmt->fetchColumn();
        if ($owner !== false) {
            return "Tên miền {$domain} đã có trong cấu hình #{$owner}.";
        }
    }

    return null;
}

function validate_backend(string $type, string $to): ?string
{
    if ($type === 'static') {
        if (str_contains($to, '..') || !preg_match('#^/[A-Za-z0-9._/-]*$#D', $to)) {
            return 'Đường dẫn tĩnh không hợp lệ.';
        }

        return null;
    }

    $pattern = match ($type) {
        'proxy' => '#^https?://([a-z0-9.-]+):([0-9]{1,5})$#iD',
        'stream' => '#^([a-z0-9.-]+):([0-9]{1,5})$#iD',
    };

    if (!preg_match($pattern, $to, $parts) || !is_valid_domain(strtolower($parts[1]))) {
        return $type === 'proxy'
            ? 'Proxy cần URL dạng http(s)://host:port.'
            : 'Stream cần địa chỉ dạng host:port.';
    }

    if ((int) $parts[2] < 1 || (int) $parts[2] > 65535) {
        return 'Cổng đích phải từ 1 đến 65535.';
    }

    return null;
}

function validate_stream_port(string $listen, string $status, ?int $id): ?string
{
    if (!preg_match('/^[1-9][0-9]{0,4}$/D', $listen) || (int) $listen > 65535) {
        return 'Cổng lắng nghe phải từ 1 đến 65535.';
    }

    $port = (int) $listen;
    if (in_array($port, [80, 443, 2087, 18080, 18081, 18082, 19869], true)) {
        return 'Cổng này được dành cho dịch vụ của Miz HProxy.';
    }

    if ($status === 'on') {
        $stmt = db()->prepare('SELECT id, data FROM domains WHERE type = :type AND status = :status');
        $stmt->execute([':type' => 'stream', ':status' => 'on']);

        foreach ($stmt as $row) {
            if ((int) $row['id'] !== $id && json_decode($row['data'], true)['listen'] === $port) {
                return 'Cổng lắng nghe đã được dùng bởi stream #' . $row['id'] . '.';
            }
        }
    }

    return null;
}

function keepalive_timeout_value(): string
{
    $value = trim((string) get_setting('client_keepalive_timeout', '60'));

    if (preg_match('/^\d+(ms|s|m|h|d)?$/', $value) !== 1) {
        $value = '60';
    }

    if (preg_match('/^\d+$/', $value)) {
        $value .= 's';
    }

    return $value;
}

// Bootstrap database schema and defaults.
db()->exec(
    'CREATE TABLE IF NOT EXISTS `domains` (
        `id` INTEGER PRIMARY KEY AUTOINCREMENT,
        `domains` TEXT NOT NULL DEFAULT \'\',
        `status` TEXT NOT NULL DEFAULT \'on\',
        `type` TEXT NOT NULL,
        `data` TEXT NOT NULL,
        `date_created` INTEGER NOT NULL,
        `date_updated` INTEGER NOT NULL
    )'
);

db()->exec(
    'CREATE TABLE IF NOT EXISTS `settings` (
        `key` TEXT PRIMARY KEY,
        `value` TEXT
    )'
);

if (!has_setting('client_keepalive_timeout')) {
    set_setting('client_keepalive_timeout', '60');
}

if (!has_setting('password')) {
    set_setting('password', password_hash('!!!123456789!!!', PASSWORD_DEFAULT));
}

if (!has_setting('date_updated')) {
    touch_updated();
}

if (PHP_SAPI !== 'cli') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $https = (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name('miz_hproxy');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $https,
        ]);
        session_start();
    }

    if (!defined('MIZ_NO_AUTH') && !is_logged_in()) {
        redirect('login.php');
    }
}
