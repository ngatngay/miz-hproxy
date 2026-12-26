<?php

define('MIZ_VERSION', '0.0.0');
define('MIZ_ADMIN_PASSWORD', '!!!123456789!!!');
define('MIZ_ROOT', dirname(__DIR__));
define('MIZ_PANEL', __DIR__);
define('MIZ_DATA', MIZ_ROOT . '/data');
define('MIZ_DB', MIZ_DATA . '/data.db');
define('MIZ_QUEUE_LOG', MIZ_DATA . '/queue.log');
define('MIZ_TPL', MIZ_ROOT . '/template');
define('MIZ_ACME_HOME', MIZ_DATA . '/acme');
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
    $row['domains'] = $row['domains'] === ''
        ? []
        : explode("\n", trim($row['domains'], "\n"));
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

function setting_get(string $key, mixed $default = null): mixed
{
    $stmt = db()->prepare('SELECT "value" FROM settings WHERE "key" = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();

    return $value === false ? $default : $value;
}

function setting_set(string $key, mixed $value): void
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

function setting_get_client_keepalive(): int
{
    return (int) setting_get('client_keepalive_timeout');
}

function setting_set_client_keepalive(int $time): void
{
    setting_set('client_keepalive_timeout', $time);
}

function setting_has_update(): bool
{
    return (bool) setting_get('update', 0);
}

function setting_set_update(int $update): void
{
    setting_set('update', (int) ($update === 1));
}

function cert_exists(string $domain): bool
{
    return is_file("/miz-hproxy/data/acme/{$domain}/fullchain.cer")
        && is_file("/miz-hproxy/data/acme/{$domain}/{$domain}.key");
}

function cert_get(string $domain): array
{
    $command = '/miz-hproxy/bin/acme.sh'
        . ' --home /miz-hproxy/data/acme'
        . ' --server letsencrypt'
        . ' --issue'
        . ' --standalone'
        . ' --httpport 18082'
        . ' --keylength 2048'
        . ' -d ' . escapeshellarg($domain)
        . ' 2>&1';

    exec($command, $output, $exit_code);

    return [$exit_code, $output];
}

function cert_renew(string $domain): array
{
    $command = '/miz-hproxy/bin/acme.sh'
        . ' --home /miz-hproxy/data/acme'
        . ' --server letsencrypt'
        . ' --renew'
        . ' --keylength 2048'
        . ' -d ' . escapeshellarg($domain)
        . ' 2>&1';

    exec($command, $output, $exit_code);

    return [$exit_code, $output];
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

if (setting_get('client_keepalive_timeout') === null) {
    setting_set_client_keepalive(60);
}

if (setting_get('password') === null) {
    setting_set('password', password_hash(MIZ_ADMIN_PASSWORD, PASSWORD_DEFAULT));
}

if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');

    $username = $_SERVER['PHP_AUTH_USER'] ?? '';
    $password = $_SERVER['PHP_AUTH_PW'] ?? '';
    $stored = $username === 'admin' ? (string) setting_get('password', '') : '';

    if ($stored === '' || !password_verify($password, $stored)) {
        header('WWW-Authenticate: Basic realm="Miz HProxy"', true, 401);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Yêu cầu xác thực.');
    }
}
