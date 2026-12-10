<?php
// Development WHMCS only: tests/dev-setup.php copies this file to includes/hooks/.
//
// Mollie refuses a localhost webhook URL, even in test mode, so payments from the development
// WHMCS are created with a public placeholder. Deliver the webhook by hand:
//   docker exec <whmcs container> curl -s -d id=tr_... http://localhost/modules/gateways/mollie/callback.php

use Mollie\Api\HttpAdapter\CurlMollieHttpAdapter;
use Mollie\Api\HttpAdapter\MollieHttpAdapterInterface;
use Mollie\Api\MollieApiClient;

const WHMCS_DEV_MOLLIE_WEBHOOK_PLACEHOLDER = 'https://example.com/whmcs-dev/mollie-webhook';

function mollie_client($apiKey)
{
    $adapter = new class (new CurlMollieHttpAdapter()) implements MollieHttpAdapterInterface {
        private $curl;

        public function __construct(MollieHttpAdapterInterface $curl)
        {
            $this->curl = $curl;
        }

        public function send($httpMethod, $url, $headers, $httpBody)
        {
            $body = $httpBody ? json_decode($httpBody, true) : null;
            if (is_array($body) && isset($body['webhookUrl'])) {
                logActivity('whmcs-dev: Mollie webhook URL ' . $body['webhookUrl'] . ' replaced by ' . WHMCS_DEV_MOLLIE_WEBHOOK_PLACEHOLDER);
                $body['webhookUrl'] = WHMCS_DEV_MOLLIE_WEBHOOK_PLACEHOLDER;
                $httpBody = json_encode($body);
            }

            return $this->curl->send($httpMethod, $url, $headers, $httpBody);
        }

        public function versionString()
        {
            return $this->curl->versionString();
        }
    };

    $mollie = new MollieApiClient($adapter);
    $mollie->setApiKey($apiKey);

    return $mollie;
}
