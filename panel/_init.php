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
    set_setting('password', password_hash(MIZ_ADMIN_PASSWORD, PASSWORD_DEFAULT));
}

if (!has_setting('date_updated')) {
    touch_updated();
}

if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');

    $username = $_SERVER['PHP_AUTH_USER'] ?? '';
    $password = $_SERVER['PHP_AUTH_PW'] ?? '';
    $stored = $username === 'admin' ? (string) get_setting('password', '') : '';

    if ($stored === '' || !password_verify($password, $stored)) {
        header('WWW-Authenticate: Basic realm="Miz HProxy"', true, 401);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Yêu cầu xác thực.');
    }
}
