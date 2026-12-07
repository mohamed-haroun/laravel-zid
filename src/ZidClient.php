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
use MohamedHaroun\Zid\Resources\Subscriptions;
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
     * The merchant's subscription to your app. Needs the third_subscription_read scope.
     */
    public function subscription(): Subscriptions
    {
        return new Subscriptions($this);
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
    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function send(string $method, string $path, array $options, bool $productHeaders): array
    {
        $url = rtrim((string) ($this->config['base_url'] ?? 'https://api.zid.sa/v1'), '/').'/'.ltrim($path, '/');

        $times = (int) ($this->config['retry']['times'] ?? 2);
        $attempts = max(1, $times + 1);

        for ($attempt = 1; ; $attempt++) {
            $response = $this->pending($productHeaders)->send($method, $url, $options);

            if (! $response->failed()) {
                $json = $response->json();

                return is_array($json) ? $json : [];
            }

            $exception = $this->exceptionFor($response);

            // Retrying a 401, 403 or 422 only burns the rate limit: the answer
            // will not change. Zid rate-limits 60 requests per minute per app
            // per store, so a retry waits for Retry-After when it is given.
            if ($attempt >= $attempts || ! $this->retryable($response)) {
                throw $exception;
            }

            $this->pause($response, $attempt);
        }
    }

    protected function retryable(Response $response): bool
    {
        $status = $response->status();

        return $status === 429 || $status === 408 || $status >= 500;
    }

    protected function pause(Response $response, int $attempt): void
    {
        $cap = (int) ($this->config['retry']['max_wait_ms'] ?? 5000);
        $base = (int) ($this->config['retry']['sleep_ms'] ?? 500);

        $retryAfter = $response->header('Retry-After');
        $ms = is_numeric($retryAfter)
            ? (int) round((float) $retryAfter * 1000)
            : $base * (2 ** ($attempt - 1));

        $ms = max(0, min($ms, $cap));

        if ($ms > 0) {
            usleep($ms * 1000);
        }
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
            $this->extractFields($body),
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
     * Field errors from a 422: {error: {fields: {field: [messages]}}}.
     *
     * @param  array<string, mixed>|null  $body
     * @return array<string, list<string>>
     */
    protected function extractFields(?array $body): array
    {
        $fields = $body['error']['fields'] ?? $body['errors'] ?? null;

        if (! is_array($fields)) {
            return [];
        }

        $out = [];

        foreach ($fields as $field => $messages) {
            if (! is_string($field)) {
                continue;
            }

            $out[$field] = array_values(array_map(
                fn ($m) => is_scalar($m) ? (string) $m : (json_encode($m) ?: ''),
                is_array($messages) ? $messages : [$messages],
            ));
        }

        return $out;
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
