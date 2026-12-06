<?php

namespace MohamedHaroun\Zid;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use MohamedHaroun\Zid\Exceptions\RateLimitException;
use MohamedHaroun\Zid\Exceptions\ZidException;
use MohamedHaroun\Zid\Resources\Account;
use MohamedHaroun\Zid\Resources\Customers;
use MohamedHaroun\Zid\Resources\Orders;
use MohamedHaroun\Zid\Resources\Products;
use MohamedHaroun\Zid\Resources\Webhooks;

/**
 * A client bound to one merchant's store: one Authorization token plus the
 * X-Manager-Token that came with it.
 */
class ZidClient
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected Factory $http,
        protected array $config,
        protected string $authorization,
        protected string $managerToken,
        protected ?string $storeId = null,
    ) {
    }

    public function account(): Account
    {
        return new Account($this);
    }

    public function products(): Products
    {
        return new Products($this);
    }

    public function orders(): Orders
    {
        return new Orders($this);
    }

    public function customers(): Customers
    {
        return new Customers($this);
    }

    public function webhooks(): Webhooks
    {
        return new Webhooks($this, (string) ($this->config['app_id'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = [], bool $productHeaders = false): array
    {
        return $this->send('GET', $path, ['query' => $query], $productHeaders);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function post(string $path, array $data = [], bool $productHeaders = false): array
    {
        return $this->send('POST', $path, ['json' => $data], $productHeaders);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function put(string $path, array $data = [], bool $productHeaders = false): array
    {
        return $this->send('PUT', $path, ['json' => $data], $productHeaders);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function patch(string $path, array $data = [], bool $productHeaders = false): array
    {
        return $this->send('PATCH', $path, ['json' => $data], $productHeaders);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function delete(string $path, array $query = [], bool $productHeaders = false): array
    {
        return $this->send('DELETE', $path, ['query' => $query], $productHeaders);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function send(string $method, string $path, array $options, bool $productHeaders): array
    {
        $response = $this->pending($productHeaders)->send(
            $method,
            rtrim((string) ($this->config['base_url'] ?? 'https://api.zid.sa/v1'), '/').'/'.ltrim($path, '/'),
            $options,
        );

        if ($response->failed()) {
            throw $this->exceptionFor($response);
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    protected function pending(bool $productHeaders): PendingRequest
    {
        $request = $this->http
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 30))
            ->withToken($this->authorization)
            ->withHeaders([
                'X-Manager-Token' => $this->managerToken,
                'Accept-Language' => in_array($this->config['locale'] ?? 'en', ['en', 'ar'], true)
                    ? $this->config['locale'] ?? 'en'
                    : 'en',
            ]);

        // Zid's product endpoints list Access-Token (same value as the manager
        // token), Store-Id and Role headers in their docs.
        if ($productHeaders) {
            $headers = [
                'Access-Token' => $this->managerToken,
                'Role' => 'Manager',
            ];

            if ($this->storeId !== null && $this->storeId !== '') {
                $headers['Store-Id'] = $this->storeId;
            }

            $request = $request->withHeaders($headers);
        }

        return $request;
    }

    protected function exceptionFor(Response $response): ZidException
    {
        $body = $response->json();
        $body = is_array($body) ? $body : null;
        $code = $this->extractCode($body);
        $message = $this->extractMessage($body, $response->body());
        $status = $response->status();

        if ($status === 429) {
            $retryAfter = $response->header('Retry-After');

            return new RateLimitException(
                'Zid rate limit hit: '.$message,
                $body,
                is_numeric($retryAfter) ? (int) $retryAfter : null,
                $code,
            );
        }

        return new ZidException(
            'Zid API error (HTTP '.$status.'): '.$message,
            $status,
            $body,
            $code,
        );
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    protected function extractCode(?array $body): ?string
    {
        if ($body === null) {
            return null;
        }

        $code = $body['message']['code'] ?? $body['error']['code'] ?? null;

        return is_scalar($code) ? (string) $code : null;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    protected function extractMessage(?array $body, string $raw): string
    {
        if ($body !== null) {
            foreach ([
                $body['message']['description'] ?? null,
                $body['error']['message'] ?? null,
                is_string($body['message'] ?? null) ? $body['message'] : null,
            ] as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    return $candidate;
                }
            }
        }

        return mb_substr($raw, 0, 200) ?: 'no response body';
    }
}
