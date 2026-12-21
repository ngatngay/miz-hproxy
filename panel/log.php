<?php

require __DIR__ . '/_init.php';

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

echo <<<'HTML'
<script type="module">
const log = document.getElementById('queue-log');

const load = async () => {
  const response = await fetch('log.php', { method: 'POST' });
  const content = await response.text();

  if (log.textContent !== content) {
    log.textContent = content;
  }
};

load();
window.setInterval(load, 5000);
</script>
HTML;

require __DIR__ . '/_footer.php';
