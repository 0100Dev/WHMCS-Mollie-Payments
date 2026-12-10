<?php

use Mollie\Api\MollieApiClient;
use WhmcsDev\Testing\TestCase;
use WhmcsDev\Testing\Whmcs;

abstract class MollieTestCase extends TestCase
{
    /** @var FakeMollieAdapter */
    protected $fake;

    /** @var MollieApiClient */
    protected $mollie;

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_GET = $_POST = [];

        $GLOBALS['whmcs']->load_function('gateway');
        $GLOBALS['whmcs']->load_function('invoice');

        $this->fake = new FakeMollieAdapter();
        $this->mollie = new MollieApiClient($this->fake);
        $this->mollie->setApiKey(MOLLIE_TEST_API_KEY);
    }

    /**
     * The params WHMCS passes to <gateway>_link for an unpaid invoice.
     */
    protected function linkParams($gateway, array $clientOverrides = [], $amount = '12.50')
    {
        $clientId = Whmcs::createClient($clientOverrides);
        $invoiceId = Whmcs::createInvoice($clientId, [['Hosting', $amount]]);
        $currency = getCurrency($clientId);
        $systemUrl = \WHMCS\Config\Setting::getValue('SystemURL');

        return array_merge(getGatewayVariables($gateway, $invoiceId), [
            'invoiceid' => $invoiceId,
            'description' => 'Invoice #' . $invoiceId,
            'amount' => $amount,
            'currency' => $currency['code'],
            'systemurl' => $systemUrl,
            'returnurl' => $systemUrl . 'viewinvoice.php?id=' . $invoiceId,
            'clientdetails' => array_merge(['userid' => $clientId, 'id' => $clientId], $clientOverrides),
        ]);
    }
}
