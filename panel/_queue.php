<?php

if (PHP_SAPI !== 'cli' || getenv('MIZ_HPROXY_QUEUE') !== '1') {
    fwrite(STDERR, "This is a queue service. Run it from CLI with MIZ_HPROXY_QUEUE=1.\n");
    exit(1);
}

require __DIR__ . '/_init.php';

function qlog(string $message): void
{
    $line = '[' . date('H:i d/m/Y') . '] ' . str_replace(["\r", "\n"], ' ', $message) . "\n";

    fwrite(STDOUT, $line);
    fflush(STDOUT);

    @file_put_contents(MIZ_QUEUE_LOG, $line, FILE_APPEND | LOCK_EX);
}

function acme_cert_file(string $domain): string
{
    return MIZ_ACME_HOME . '/' . $domain . '_ecc/fullchain.cer';
}

function acme_key_file(string $domain): string
{
    return MIZ_ACME_HOME . '/' . $domain . '_ecc/' . $domain . '.key';
}

function acme_issue_cert(string $domain): bool
{
    qlog("Yêu cầu SSL cho {$domain}.");

    $cmd = MIZ_ACME_CMD
        . ' --issue'
        . ' -d ' . escapeshellarg($domain);

    $output = [];
    $exit_code = 0;
    exec($cmd . ' 2>&1', $output, $exit_code);

    if (
        $exit_code !== 0
        || !is_file(acme_key_file($domain))
        || !is_file(acme_cert_file($domain))
    ) {
        qlog("Không lấy được SSL cho {$domain}: " . implode(' ', array_slice($output, -10)));
        return false;
    }

    qlog("Đã lấy SSL cho {$domain}.");
    return true;
}

$last_updated = 0;

@file_put_contents(MIZ_QUEUE_LOG, '', LOCK_EX);
qlog('INIT QUEUE');

while (true) {
    try {
        $current_updated = get_setting('date_updated');

        if ($current_updated === $last_updated) {
            sleep(5);
            continue;
        }

        qlog('Phát hiện thay đổi cấu hình.');

        $haproxy_tpl = file_get_contents(MIZ_TPL . '/haproxy.cfg');
        $apache_tpl = file_get_contents(MIZ_TPL . '/apache-vhost.conf');

        if ($haproxy_tpl === false || $apache_tpl === false) {
            throw new RuntimeException('Không đọc được template haproxy.cfg hoặc apache-vhost.conf.');
        }

        $keepalive = keepalive_timeout_value();
        $cpu_number = (int) trim((string) shell_exec('nproc'));
        $cpu_number = $cpu_number < 1 ? 1 : $cpu_number;

        $domains = [];
        $wanted_apache = [];
        $frontend = "\n\n"
            . "    option http-keep-alive\n"
            . "    timeout http-keep-alive {$keepalive}\n\n";
        $backend = '';

        foreach (get_domains() as $row) {
            $id = (int) $row['id'];

            if ((int) $row['status'] === 0) {
                qlog("Bỏ qua domain #{$id}: trạng thái tắt.");
                continue;
            }

            $domain_names = normalize_domains((string) $row['from']);

            // SSL: mỗi domain unique chỉ xử lý một lần.
            foreach ($domain_names as $domain) {
                if (isset($domains[$domain])) {
                    continue;
                }

                $domains[$domain] = true;

                if (!is_valid_domain($domain)) {
                    qlog("Bỏ qua domain không hợp lệ #{$id}: {$domain}");
                    continue;
                }

                if (str_starts_with($domain, '*.')) {
                    qlog("Bỏ qua SSL wildcard {$domain}, cần cấp thủ công.");
                    continue;
                }

                $cert = acme_cert_file($domain);

                if (!is_file($cert)) {
                    acme_issue_cert($domain);
                }
            }

            try {
                $target = parse_backend((string) $row['to']);
            } catch (InvalidArgumentException $e) {
                qlog("Bỏ qua domain #{$id}: " . $e->getMessage());
                continue;
            }

            $valid_domains = [];

            foreach ($domain_names as $domain) {
                if (is_valid_domain($domain)) {
                    $valid_domains[] = $domain;
                }
            }

            if ($valid_domains === []) {
                continue;
            }

            // HAProxy: ACL + backend.
            $acl = 'miz_acl_' . $id;

            foreach ($valid_domains as $domain) {
                if (str_starts_with($domain, '*.')) {
                    $frontend .= "    acl {$acl} ssl_fc_sni -m end " . substr($domain, 1) . "\n";
                } else {
                    $frontend .= "    acl {$acl} ssl_fc_sni -i {$domain}\n";
                }
            }

            $frontend .= "    use_backend miz_backend_{$id} if {$acl}\n\n";

            $ssl_option = $target['scheme'] === 'https' ? ' ssl verify none sni ssl_fc_sni' : '';

            $backend .= "backend miz_backend_{$id}\n";
            $backend .= '    description ' . implode(', ', $valid_domains) . "\n";
            $backend .= "    mode http\n";
            $backend .= "    option forwardfor except 127.0.0.1\n";
            $backend .= "    http-reuse always\n";
            $backend .= "    server proxy {$target['host']}:{$target['port']}"
                . ' check'
                . ' pool-low-conn ' . ($cpu_number * 2)
                . ' pool-purge-delay 900s'
                . $ssl_option;
            $backend .= "\n\n";

            // Apache vhost cho backend static.
            if ($target['path'] === null) {
                continue;
            }

            $dir = rtrim('/home/www/' . trim($target['path'], '/'), '/');

            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            @chown($dir, 'www-data');
            @chgrp($dir, 'www-data');

            $vhost = str_replace(
                ['{{ domain }}', '{{ domains }}', '{{ dir }}'],
                [$valid_domains[0], implode(' ', $valid_domains), $dir],
                $apache_tpl
            );

            $file = '/etc/apache2/sites-available/9-' . $id . '.conf';

            if (file_put_contents($file, $vhost) === false) {
                qlog("Không ghi được Apache vhost: {$file}");
                continue;
            }

            @unlink('/etc/apache2/sites-enabled/9-' . $id . '.conf');
            @symlink($file, '/etc/apache2/sites-enabled/9-' . $id . '.conf');

            $wanted_apache[$file] = true;
        }

        // Xoá Apache vhost không còn dùng.
        foreach (glob('/etc/apache2/sites-available/9-*.conf') ?: [] as $file) {
            if (!isset($wanted_apache[$file])) {
                @unlink($file);
            }
        }

        foreach (glob('/etc/apache2/sites-enabled/9-*.conf') ?: [] as $link) {
            if (!isset($wanted_apache['/etc/apache2/sites-available/' . basename($link)])) {
                @unlink($link);
            }
        }

        // Copy toàn bộ certificate hiện hữu cho HAProxy.
        $wanted_pem = [];
        $copied = 0;

        foreach (glob(MIZ_ACME_HOME . '/*_ecc/fullchain.cer') ?: [] as $fullchain) {
            $dir = dirname($fullchain);
            $domain = substr(basename($dir), 0, -4); // bỏ hậu tố _ecc
            $key_path = $dir . '/' . $domain . '.key';

            if (!is_valid_domain($domain) || str_starts_with($domain, '*.')) {
                continue;
            }

            if (!is_file($key_path)) {
                qlog("Bỏ qua certificate thiếu private key: {$domain}");
                continue;
            }

            $chain = @file_get_contents($fullchain);
            $key = @file_get_contents($key_path);

            if ($chain === false || $key === false) {
                qlog("Không đọc được certificate: {$domain}");
                continue;
            }

            $pem = '/var/lib/haproxy/certs/9-' . $domain . '.pem';

            if (file_put_contents($pem, $chain . $key) === false) {
                qlog("Không ghi được PEM: {$pem}");
                continue;
            }

            chmod($pem, 0600);
            $wanted_pem[$pem] = true;
            $copied++;
        }

        foreach (glob('/var/lib/haproxy/certs/9-*.pem') ?: [] as $pem) {
            if (!isset($wanted_pem[$pem])) {
                @unlink($pem);
            }
        }

        qlog("Đã đồng bộ {$copied} certificate cho HAProxy.");

        // Apply Apache.
        $output = [];
        $exit_code = 0;
        exec('apachectl configtest 2>&1', $output, $exit_code);

        if ($exit_code !== 0) {
            qlog('apachectl configtest lỗi: ' . implode(' ', array_slice($output, -10)));
        } else {
            $output = [];
            $exit_code = 0;
            exec('systemctl reload apache2 2>&1', $output, $exit_code);

            if ($exit_code !== 0) {
                qlog('Reload apache2 lỗi: ' . implode(' ', array_slice($output, -10)));
            }
        }

        // Apply HAProxy: ghi đè trực tiếp, không backup.
        $config = str_replace('#miz_frontend', $frontend, $haproxy_tpl);
        $config = str_replace('#miz_backend', $backend, $config);

        if (file_put_contents('/etc/haproxy/haproxy.cfg', $config) === false) {
            qlog('Không ghi được /etc/haproxy/haproxy.cfg.');
        } else {
            $output = [];
            $exit_code = 0;
            exec('haproxy -c -f /etc/haproxy/haproxy.cfg 2>&1', $output, $exit_code);

            if ($exit_code !== 0) {
                qlog('HAProxy config lỗi: ' . implode(' ', array_slice($output, -10)));
            } else {
                $output = [];
                $exit_code = 0;
                exec('systemctl restart haproxy 2>&1', $output, $exit_code);

                if ($exit_code !== 0) {
                    qlog('Restart haproxy lỗi: ' . implode(' ', array_slice($output, -10)));
                }
            }
        }

        $last_updated = $current_updated;

        qlog('Đã cập nhật config HAProxy/Apache.');
    } catch (Throwable $e) {
        qlog('ERROR: ' . $e->getMessage());
    }

    sleep(5);
}
