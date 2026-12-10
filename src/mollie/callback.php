<?php

require_once __DIR__ . '/../../../init.php';

$whmcs->load_function('gateway');
$whmcs->load_function('invoice');

require_once __DIR__ . '/mollie.php';

list($status, $message) = mollie_process_webhook(isset($_POST['id']) ? (string) $_POST['id'] : '');

http_response_code($status);
echo $message;
