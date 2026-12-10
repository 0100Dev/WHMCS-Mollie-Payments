<?php

use WhmcsDev\Testing\Whmcs;

const MOLLIE_TEST_API_KEY = 'test_whmcsdevwhmcsdevwhmcsdevwhmcsdev';

foreach (['mollieideal_devapp' => 'Mollie iDEAL', 'molliecheckout_devapp' => 'Mollie Checkout'] as $gateway => $name) {
    Whmcs::activateGateway($gateway, ['key' => MOLLIE_TEST_API_KEY], $name);
}

require_once ROOTDIR . '/modules/gateways/mollieideal_devapp.php';
mollie_ensure_table();

require_once __DIR__ . '/FakeMollieAdapter.php';
require_once __DIR__ . '/MollieTestCase.php';
