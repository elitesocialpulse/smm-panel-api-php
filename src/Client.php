<?php

declare(strict_types=1);

namespace Elitesocialpulse\SmmApi;

/**
 * Client for the Elitesocialpulse SMM panel API (standard v2 format).
 *
 * Every call is an HTTP POST to a single endpoint with your API key and an
 * "action" parameter. Responses are JSON and are returned as PHP arrays.
 *
 * API documentation: https://elitesocialpulse.com/api
 */
final class Client
{
    public const DEFAULT_ENDPOINT = 'https://elitesocialpulse.com/api/v2';

    /** @var string */
    private $apiKey;

    /** @var string */
    private $endpoint;

    /** @var int */
    private $timeout;

    /** @var callable|null */
    private $transport;

    /**
     * @param string        $apiKey    Your API key from the Account page.
     * @param string        $endpoint  API URL. Leave the default unless told otherwise.
     * @param int           $timeout   Request timeout in seconds.
     * @param callable|null $transport Optional function(string $url, array $fields, int $timeout): string,
     *                                 useful for tests. Uses cURL when null.
     */
    public function __construct(
        string $apiKey,
        string $endpoint = self::DEFAULT_ENDPOINT,
        int $timeout = 30,
        ?callable $transport = null
    ) {
        if (trim($apiKey) === '') {
            throw new \InvalidArgumentException('API key must not be empty.');
        }

        $this->apiKey = $apiKey;
        $this->endpoint = $endpoint;
        $this->timeout = $timeout;
        $this->transport = $transport;
    }

    /**
     * List all services available to your account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function services(): array
    {
        return $this->request('services');
    }

    /**
     * Place an order.
     *
     * Default services need "link" and "quantity". Drip-feed orders add
     * "runs" and "interval". Other service types use their own fields
     * (for example "comments" for custom comments); pass them in $extra.
     *
     * @param int                  $service  Service ID from services().
     * @param string               $link     Public link the service expects.
     * @param int|null             $quantity Quantity, or null for services that don't use it.
     * @param array<string, mixed> $extra    Any additional parameters.
     *
     * @return array<string, mixed> For example ['order' => 23501].
     */
    public function add(int $service, string $link, ?int $quantity = null, array $extra = []): array
    {
        $fields = ['service' => $service, 'link' => $link];
        if ($quantity !== null) {
            $fields['quantity'] = $quantity;
        }

        return $this->request('add', array_merge($fields, $extra));
    }

    /**
     * Get the status of one order.
     *
     * @return array<string, mixed> charge, start_count, status, remains, currency.
     */
    public function status(int $order): array
    {
        return $this->request('status', ['order' => $order]);
    }

    /**
     * Get the status of up to 100 orders in one request.
     *
     * @param int[] $orders
     *
     * @return array<string, array<string, mixed>> Keyed by order ID. Items may contain an "error".
     */
    public function multiStatus(array $orders): array
    {
        return $this->request('status', ['orders' => self::idList($orders)], false);
    }

    /**
     * Request a refill for one order.
     *
     * @return array<string, mixed> For example ['refill' => '1'].
     */
    public function refill(int $order): array
    {
        return $this->request('refill', ['order' => $order]);
    }

    /**
     * Request refills for up to 100 orders.
     *
     * @param int[] $orders
     *
     * @return array<int, array<string, mixed>> Items may contain an "error".
     */
    public function multiRefill(array $orders): array
    {
        return $this->request('refill', ['orders' => self::idList($orders)], false);
    }

    /**
     * Get the status of one refill.
     *
     * @return array<string, mixed> For example ['status' => 'Completed'].
     */
    public function refillStatus(int $refill): array
    {
        return $this->request('refill_status', ['refill' => $refill]);
    }

    /**
     * Get the status of up to 100 refills.
     *
     * @param int[] $refills
     *
     * @return array<int, array<string, mixed>> Items may contain an "error".
     */
    public function multiRefillStatus(array $refills): array
    {
        return $this->request('refill_status', ['refills' => self::idList($refills)], false);
    }

    /**
     * Ask to cancel up to 100 orders.
     *
     * @param int[] $orders
     *
     * @return array<int, array<string, mixed>> Items may contain an "error".
     */
    public function cancel(array $orders): array
    {
        return $this->request('cancel', ['orders' => self::idList($orders)], false);
    }

    /**
     * Get your account balance.
     *
     * @return array<string, mixed> balance and currency.
     */
    public function balance(): array
    {
        return $this->request('balance');
    }

    /**
     * Send one API request and decode the JSON response.
     *
     * @param array<string, mixed> $params
     * @param bool                 $throwOnError Throw when the response is a single {"error": "..."} object.
     *
     * @return array<mixed>
     */
    private function request(string $action, array $params = [], bool $throwOnError = true): array
    {
        $fields = array_merge(['key' => $this->apiKey, 'action' => $action], $params);

        $body = $this->transport !== null
            ? ($this->transport)($this->endpoint, $fields, $this->timeout)
            : $this->post($fields);

        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new ApiException('Unexpected response from the API: ' . substr($body, 0, 200));
        }

        if ($throwOnError && isset($data['error']) && is_string($data['error'])) {
            throw new ApiException($data['error']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): string
    {
        if (!function_exists('curl_init')) {
            throw new ApiException('The cURL extension is required.');
        }

        $ch = curl_init($this->endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_USERAGENT => 'elitesocialpulse-smm-api-php/1.0',
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $errno !== 0) {
            throw new ApiException('Request failed: ' . $error);
        }

        if ($code >= 500) {
            throw new ApiException('Server error (HTTP ' . $code . '). Wait and try again.');
        }

        return (string) $body;
    }

    /**
     * @param int[] $ids
     */
    private static function idList(array $ids): string
    {
        if ($ids === []) {
            throw new \InvalidArgumentException('Provide at least one ID.');
        }
        if (count($ids) > 100) {
            throw new \InvalidArgumentException('A maximum of 100 IDs can be sent in one request.');
        }

        return implode(',', array_map('intval', $ids));
    }
}
