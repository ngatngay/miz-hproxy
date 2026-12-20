<?php

if (!defined('MIZ_BOOTSTRAPPED')) {
    exit;
}

$title = $title ?? 'Miz HProxy';
$css_version = (int) (@filemtime(__DIR__ . '/panel.css') ?: 0);

echo '<!doctype html>';
echo '<html lang="vi">';
echo '<head>';
echo '<meta charset="utf-8">';
echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<title>' . e($title) . ' - Miz HProxy</title>';
echo '<link rel="stylesheet" href="panel.css?v=' . $css_version . '">';
echo '</head>';
echo '<body>';

echo '<header class="topbar">';
echo '<nav aria-label="Chính">';
echo '<a class="brand" href="index.php">Miz HProxy</a>';
echo '<button class="menu-toggle" type="button" aria-controls="main-nav" aria-expanded="false" aria-label="Mở menu">';
echo '<span aria-hidden="true"></span>';
echo '</button>';
echo '<ul class="menu" id="main-nav">';
echo '<li><a href="index.php">Domains</a></li>';
echo '<li><a href="stats.php">Stats</a></li>';
echo '<li><a href="task.php">Tasks</a></li>';
echo '<li><a href="setting.php">Settings</a></li>';
echo '</ul>';
echo '</nav>';
echo '</header>';

echo '<main id="main">';
