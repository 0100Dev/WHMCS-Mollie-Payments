<?php

use Mollie\Api\HttpAdapter\CurlMollieHttpAdapter;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Types\PaymentMethod;
use WHMCS\Config\Setting;
use WHMCS\Database\Capsule;

require_once __DIR__ . '/vendor/autoload.php';

function mollie_config()
{
    return array(
        'key' => array(
            'FriendlyName' => 'API key',
            'Type' => 'text',
            'Size' => '35',
            'Description' => 'Your channels API key.'
        )
    );
}

// A hook may define mollie_client first; the development WHMCS does (tests/dev/mollie-client.php).
if (!function_exists('mollie_client')) {
    function mollie_client($apiKey)
    {
        // Explicit adapter: without it the client uses the Guzzle that WHMCS ships, which differs per release.
        $mollie = new MollieApiClient(new CurlMollieHttpAdapter());
        $mollie->setApiKey($apiKey);

        return $mollie;
    }
}

function mollie_language(array $params)
{
    $candidates = array(
        isset($params['clientdetails']['language']) ? $params['clientdetails']['language'] : null,
        isset($_SESSION['Language']) ? $_SESSION['Language'] : null,
        Setting::getValue('Language'),
    );

    $language = 'english';

    foreach ($candidates as $candidate) {
        $candidate = strtolower((string) $candidate);

        if (preg_match('/^[a-z_-]+$/', $candidate) && file_exists(__DIR__ . '/lang/' . $candidate . '.php')) {
            $language = $candidate;
            break;
        }
    }

    /* @var array $_GATEWAYLANG */
    require __DIR__ . '/lang/english.php';
    $english = $_GATEWAYLANG;

    require __DIR__ . '/lang/' . $language . '.php';

    return array_merge($english, $_GATEWAYLANG);
}

function mollie_ensure_table()
{
    if (!Capsule::schema()->hasTable('gateway_mollie')) {
        Capsule::statement('CREATE TABLE IF NOT EXISTS `gateway_mollie` (`id` int(11) NOT NULL AUTO_INCREMENT, `paymentid` varchar(64), `amount` double NOT NULL, `currencyid` int(11) NOT NULL, `ip` varchar(50) NOT NULL, `userid` int(11) NOT NULL, `invoiceid` int(11) NOT NULL, `status` ENUM(\'open\',\'paid\',\'closed\') NOT NULL DEFAULT \'open\', `method` VARCHAR(25) NOT NULL,  `created` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, `updated` timestamp NULL DEFAULT NULL, PRIMARY KEY (`id`), UNIQUE KEY `paymentid` (`paymentid`)) ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=latin1;');

        return;
    }

    if (count(Capsule::select("SHOW COLUMNS FROM `gateway_mollie` WHERE `Field` = 'paymentid' AND `Type` LIKE '%64%'")) == 0) {
        Capsule::statement('ALTER TABLE `gateway_mollie` CHANGE `paymentid` `paymentid` VARCHAR(64);');
    }
}

function mollie_start_payment(array $params, $method, ?MollieApiClient $mollie = null)
{
    $mollie = $mollie ?: mollie_client($params['key']);

    $transactionId = Capsule::table('gateway_mollie')->insertGetId(array(
        'amount' => $params['amount'],
        'currencyid' => (int) Capsule::table('tblcurrencies')->where('code', $params['currency'])->value('id'),
        'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
        'userid' => $params['clientdetails']['userid'],
        'invoiceid' => $params['invoiceid'],
        'method' => (string) $method,
    ));

    $payment = array(
        'amount' => array(
            'value' => $params['amount'],
            'currency' => $params['currency'],
        ),
        'method' => $method,
        'description' => $params['description'],
        'redirectUrl' => $params['returnurl'] . '&check_payment=' . $transactionId,
        'webhookUrl' => rtrim($params['systemurl'], '/') . '/modules/gateways/mollie/callback.php',
        'metadata' => array(
            'invoice_id' => $params['invoiceid'],
        ),
    );

    if ($method == PaymentMethod::BANKTRANSFER) {
        $payment['dueDate'] = date('Y-m-d', strtotime('+100 days'));
    }

    $payment = $mollie->payments->create($payment);

    Capsule::table('gateway_mollie')->where('id', $transactionId)->update(array('paymentid' => $payment->id));

    return $payment->getCheckoutUrl();
}

function mollie_link($params, $method = PaymentMethod::IDEAL)
{
    if (substr($params['returnurl'], 0, 1) == '/')
        $params['returnurl'] = $params['systemurl'] . $params['returnurl'];

    $_GATEWAYLANG = mollie_language($params);

    mollie_ensure_table();

    if (isset($_GET['check_payment']) && ctype_digit($_GET['check_payment'])) {
        $status = Capsule::table('gateway_mollie')->where('id', $_GET['check_payment'])->value('status');

        if ($status === null) {
            return '<p>' . $_GATEWAYLANG['errorTransactionNotFound'] . '</p>';
        }

        if ($status == 'paid') {
            header('location: ' . $params['returnurl'] . '&paymentsuccess=true');
            exit();
        } else if ($status == 'closed') {
            header('location: ' . $params['returnurl'] . '&paymentfailed=true');
            exit();
        }

        return '<br/><img src="' . $params['systemurl'] . 'modules/gateways/mollie/ajax_loader.gif" /><br/>' . $_GATEWAYLANG['checkPayment'] . ' <script> window.onload = function(){ setTimeout("location.reload(true);", 2000); } </script>';
    }

    if (isset($_POST['start']) || isset($_POST['issuer']) || (isset($_GET['a']) && $_GET['a'] == 'complete') || (isset($_GET['action']) && ($_GET['action'] == 'addfunds' || $_GET['action'] == 'masspay') && isset($_POST['paymentmethod']) && $_POST['paymentmethod'] == 'mollie' . $method)) {
        header('Location: ' . mollie_start_payment($params, $method));
        exit();
    }

    $labelKey = 'payWith' . ucfirst((string) $method);
    $label = isset($_GATEWAYLANG[$labelKey]) ? $_GATEWAYLANG[$labelKey] : $_GATEWAYLANG['payNow'];

    return '<form action="viewinvoice.php?id=' . $params['invoiceid'] . '" method="POST">'
        . '<input type="submit" name="start" value="' . htmlspecialchars($label, ENT_QUOTES) . '" /></form>';
}

/**
 * @return array{0: int, 1: string} HTTP status and response body for Mollie
 */
function mollie_process_webhook($paymentId, ?MollieApiClient $mollie = null)
{
    if ($paymentId === '') {
        logTransaction('mollieunknown', $_POST, 'Callback - Failure 0 (Arg mismatch)');

        return array(500, 'Arg mismatch');
    }

    $transaction = Capsule::table('gateway_mollie')->where('paymentid', $paymentId)->first();

    if (!$transaction) {
        logTransaction('mollieunknown', array('id' => $paymentId), 'Callback - Failure 2 (Transaction not found)');

        return array(500, 'Transaction not found');
    }

    $transaction = (array) $transaction;

    $method = $transaction['method'];

    if (empty($method)) {
        $method = 'checkout';
    }

    $gateway = getGatewayVariables('mollie' . $method . '_devapp');
    $log = array_merge($transaction, array('id' => $paymentId));

    if ($transaction['status'] != 'open') {
        logTransaction($gateway['paymentmethod'], $log, 'Callback - Failure 3 (Transaction not open)');

        return array(500, 'Transaction not open');
    }

    $mollie = $mollie ?: mollie_client($gateway['key']);
    $payment = $mollie->payments->get($paymentId);

    if ($payment->isPaid()) {
        $userCurrency = getCurrency($transaction['userid']);

        // WHMCS books payments in the client's currency.
        if ($transaction['currencyid'] != $userCurrency['id']) {
            $transaction['amount'] = convertCurrency($transaction['amount'], $transaction['currencyid'], $userCurrency['id']);
        }

        $invoiceId = checkCbInvoiceID($transaction['invoiceid'], $gateway['paymentmethod']);

        checkCbTransID($transaction['paymentid']);

        addInvoicePayment($invoiceId, $transaction['paymentid'], $transaction['amount'], '', $gateway['paymentmethod']);

        Capsule::table('gateway_mollie')->where('id', $transaction['id'])->update(array('status' => 'paid', 'updated' => date('Y-m-d H:i:s')));

        logTransaction($gateway['paymentmethod'], $log, 'Callback - Successful (Paid)');

        return array(200, 'OK');
    }

    if (!$payment->isOpen()) {
        Capsule::table('gateway_mollie')->where('id', $transaction['id'])->update(array('status' => 'closed', 'updated' => date('Y-m-d H:i:s')));

        logTransaction($gateway['paymentmethod'], $log, 'Callback - Successful (Closed)');

        return array(200, 'OK');
    }

    logTransaction($gateway['paymentmethod'], $log, 'Callback - Failure 1 (Payment not open or paid)');

    return array(500, 'Payment not open or paid');
}
