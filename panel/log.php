<?php

require dirname(__DIR__) . '/miz.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');

    if (is_file(MIZ_QUEUE_LOG) && is_readable(MIZ_QUEUE_LOG)) {
        readfile(MIZ_QUEUE_LOG);
    } else {
        echo 'Chưa có log.';
    }

    exit;
}

$title = 'Log';
require __DIR__ . '/_header.php';

echo '<h1>Log</h1>';
echo '<input type="checkbox" id="queue-wrap"> <label for="queue-wrap">Wrap</label>';
echo '<pre id="queue-log" tabindex="0" aria-label="Nhật ký queue">Chưa có log.</pre>';

require __DIR__ . '/_footer.php';
