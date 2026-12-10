<?php

use Mollie\Api\HttpAdapter\MollieHttpAdapterInterface;

final class FakeMollieAdapter implements MollieHttpAdapterInterface
{
    /** @var array<string, array> "METHOD path" => response body */
    public $responses = [];

    /** @var array<int, array{method: string, path: string, body: ?array}> */
    public $requests = [];

    public function on($method, $path, array $response)
    {
        $this->responses[$method . ' ' . $path] = $response;

        return $this;
    }

    public function send($httpMethod, $url, $headers, $httpBody)
    {
        $path = preg_replace('#^https://api\.mollie\.com/v2/#', '', strtok($url, '?'));
        $this->requests[] = ['method' => $httpMethod, 'path' => $path, 'body' => $httpBody ? json_decode($httpBody, true) : null];

        $key = $httpMethod . ' ' . $path;
        if (!isset($this->responses[$key])) {
            throw new \RuntimeException('FakeMollieAdapter: no response for ' . $key);
        }

        return json_decode(json_encode($this->responses[$key]));
    }

    public function versionString()
    {
        return 'FakeMollieAdapter';
    }

    public static function payment($id, $status, $amount, $currency, array $extra = [])
    {
        return array_merge([
            'resource' => 'payment',
            'id' => $id,
            'mode' => 'test',
            'status' => $status,
            'amount' => ['value' => $amount, 'currency' => $currency],
            'description' => 'Invoice',
            'createdAt' => date(DATE_ATOM),
            '_links' => [
                'self' => ['href' => 'https://api.mollie.com/v2/payments/' . $id, 'type' => 'application/hal+json'],
                'checkout' => ['href' => 'https://www.mollie.com/checkout/select-method/' . $id, 'type' => 'text/html'],
            ],
        ], $status === 'paid' ? ['paidAt' => date(DATE_ATOM)] : [], $extra);
    }
}
