<?php

require __DIR__ . '/_init.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$domain = $id > 0 ? get_domain($id) : null;

if ($domain === null) {
    flash_set('danger', 'Không tìm thấy domain.');
    redirect('index.php');
}

require __DIR__ . '/_domain_form.php';
