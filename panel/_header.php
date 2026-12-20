<?php

if (!defined('MIZ_BOOTSTRAPPED')) {
    exit;
}

$title = $title ?? 'Miz HProxy';

echo '<!doctype html>';
echo '<html lang="vi">';
echo '<head>';
echo '<meta charset="utf-8">';
echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<title>' . e($title) . ' - Miz HProxy</title>';
echo '<link rel="stylesheet" href="panel.css?v=' . MIZ_VERSION . '">';
echo '</head>';
echo '<body>';

echo '<nav class="topbar" aria-label="Chính">';
echo '<a class="brand" href="index.php">Miz HProxy</a>';
echo '<a href="index.php">Domains</a>';
echo '<a href="stats.php">Stats</a>';
echo '<a href="task.php">Tasks</a>';
echo '<a href="setting.php">Settings</a>';
echo '</nav>';
echo '<main>';
