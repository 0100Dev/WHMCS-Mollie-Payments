<?php
// Run by `whmcs-dev up` and `whmcs-dev setup` (WHMCS_DEV_SETUP): makes the development WHMCS ready to
// take Mollie test payments. Set MOLLIE_TEST_KEY=test_... in whmcs-dev.local.conf or the environment.

use WHMCS\Database\Capsule;
use WhmcsDev\Testing\Whmcs;

$key = (string) getenv('MOLLIE_TEST_KEY');
if ($key !== '' && strpos($key, 'test_') !== 0) {
    fwrite(STDERR, "MOLLIE_TEST_KEY is not a Mollie test key (test_...); refusing to configure it.\n");
    exit(1);
}

$gateways = [
    'mollieideal_devapp' => 'Mollie iDEAL',
    'molliecheckout_devapp' => 'Mollie Checkout',
    'molliebanktransfer_devapp' => 'Mollie Bank Transfer',
];

foreach ($gateways as $gateway => $name) {
    if (!Capsule::table('tblpaymentgateways')->where('gateway', $gateway)->exists()) {
        Whmcs::activateGateway($gateway, ['key' => $key], $name);
        echo "Activated {$name}.\n";
    } elseif ($key !== '') {
        Capsule::table('tblpaymentgateways')->updateOrInsert(['gateway' => $gateway, 'setting' => 'key'], ['value' => $key]);
    }
}

if ($key === '' && !Capsule::table('tblpaymentgateways')->where('setting', 'key')->where('value', 'like', 'test_%')->exists()) {
    echo "No Mollie API key: set MOLLIE_TEST_KEY in whmcs-dev.local.conf, then run: whmcs-dev setup\n";
}

// Most Mollie methods, iDEAL among them, take only EUR. A new WHMCS has one currency, USD.
if (Capsule::table('tblcurrencies')->count() === 1 && Capsule::table('tblcurrencies')->where('code', 'USD')->exists()) {
    Capsule::table('tblcurrencies')->update(['code' => 'EUR', 'prefix' => '€', 'suffix' => ' EUR']);
    echo "Changed the default currency from USD to EUR.\n";
}

copy(__DIR__ . '/dev/mollie-client.php', ROOTDIR . '/includes/hooks/whmcs-dev-mollie-client.php');
