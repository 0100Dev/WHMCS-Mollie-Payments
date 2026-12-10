<?php

use WHMCS\Database\Capsule;

class PaymentFlowTest extends MollieTestCase
{
    public function testStartPaymentCreatesTheMolliePaymentAndStoresIt()
    {
        $params = $this->linkParams('mollieideal_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_start1', 'open', '12.50', $params['currency']));

        $url = mollie_start_payment($params, 'ideal', $this->mollie);

        $this->assertSame('https://www.mollie.com/checkout/select-method/tr_start1', $url);

        $body = $this->fake->requests[0]['body'];
        $this->assertSame(['value' => '12.50', 'currency' => $params['currency']], $body['amount']);
        $this->assertSame('ideal', $body['method']);
        $this->assertSame(rtrim($params['systemurl'], '/') . '/modules/gateways/mollie/callback.php', $body['webhookUrl']);
        $this->assertStringNotContainsString('//modules', $body['webhookUrl']);
        $this->assertArrayNotHasKey('dueDate', $body);

        $row = Capsule::table('gateway_mollie')->where('paymentid', 'tr_start1')->first();
        $this->assertSame((int) $params['invoiceid'], (int) $row->invoiceid);
        $this->assertSame('open', $row->status);
        $this->assertStringEndsWith('&check_payment=' . $row->id, $body['redirectUrl']);
    }

    public function testCheckoutStoresAnEmptyMethodAndBankTransferSendsADueDate()
    {
        $params = $this->linkParams('molliecheckout_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_checkout1', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, null, $this->mollie);
        $this->assertSame('', Capsule::table('gateway_mollie')->where('paymentid', 'tr_checkout1')->value('method'));

        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_bank1', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, 'banktransfer', $this->mollie);
        $this->assertArrayHasKey('dueDate', $this->fake->requests[1]['body']);
    }

    public function testPaidWebhookMarksTheInvoicePaid()
    {
        $params = $this->linkParams('mollieideal_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_paid1', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, 'ideal', $this->mollie);

        $this->fake->on('GET', 'payments/tr_paid1', FakeMollieAdapter::payment('tr_paid1', 'paid', '12.50', $params['currency']));
        $this->assertSame([200, 'OK'], mollie_process_webhook('tr_paid1', $this->mollie));

        $this->assertSame('Paid', Capsule::table('tblinvoices')->where('id', $params['invoiceid'])->value('status'));
        $this->assertEquals(12.50, Capsule::table('tblaccounts')->where('transid', 'tr_paid1')->value('amountin'));
        $this->assertSame('paid', Capsule::table('gateway_mollie')->where('paymentid', 'tr_paid1')->value('status'));

        $this->assertSame([500, 'Transaction not open'], mollie_process_webhook('tr_paid1', $this->mollie));
    }

    public function testCheckoutPaymentIsBookedOnTheCheckoutGateway()
    {
        $params = $this->linkParams('molliecheckout_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_paid2', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, null, $this->mollie);

        $this->fake->on('GET', 'payments/tr_paid2', FakeMollieAdapter::payment('tr_paid2', 'paid', '12.50', $params['currency']));
        $this->assertSame([200, 'OK'], mollie_process_webhook('tr_paid2', $this->mollie));

        $this->assertSame('molliecheckout_devapp', Capsule::table('tblaccounts')->where('transid', 'tr_paid2')->value('gateway'));
    }

    public function testExpiredWebhookClosesTheTransactionOnly()
    {
        $params = $this->linkParams('mollieideal_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_exp1', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, 'ideal', $this->mollie);

        $this->fake->on('GET', 'payments/tr_exp1', FakeMollieAdapter::payment('tr_exp1', 'expired', '12.50', $params['currency']));
        $this->assertSame([200, 'OK'], mollie_process_webhook('tr_exp1', $this->mollie));

        $this->assertSame('closed', Capsule::table('gateway_mollie')->where('paymentid', 'tr_exp1')->value('status'));
        $this->assertSame('Unpaid', Capsule::table('tblinvoices')->where('id', $params['invoiceid'])->value('status'));
    }

    public function testUnknownAndMissingPaymentIds()
    {
        $this->assertSame([500, 'Transaction not found'], mollie_process_webhook('tr_unknown', $this->mollie));
        $this->assertSame([500, 'Arg mismatch'], mollie_process_webhook('', $this->mollie));
        $this->assertSame([], $this->fake->requests);
    }

    public function testCheckPaymentShowsTheWaitPageWhileOpen()
    {
        $params = $this->linkParams('mollieideal_devapp');
        $this->fake->on('POST', 'payments', FakeMollieAdapter::payment('tr_wait1', 'open', '12.50', $params['currency']));
        mollie_start_payment($params, 'ideal', $this->mollie);

        $_GET['check_payment'] = (string) Capsule::table('gateway_mollie')->where('paymentid', 'tr_wait1')->value('id');
        $this->assertStringContainsString('Checking your payment', mollieideal_devapp_link($params));

        $_GET['check_payment'] = '999999999';
        $this->assertStringContainsString('Transaction is not found', mollieideal_devapp_link($params));
    }
}
