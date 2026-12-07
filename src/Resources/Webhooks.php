<?php

namespace MohamedHaroun\Zid\Resources;

use InvalidArgumentException;
use MohamedHaroun\Zid\ZidClient;

class Webhooks extends Resource
{
    /**
     * Merchant events you subscribe to through this API, from
     * https://docs.zid.sa/webhooks
     */
    public const EVENTS = [
        'order.create', 'order.status.update', 'order.payment_status.update',
        'product.create', 'product.update', 'product.publish', 'product.delete',
        'abandoned_cart.created', 'abandoned_cart.completed',
        'customer.create', 'customer.update', 'customer.merchant.update', 'customer.login',
        'category.create', 'category.update', 'category.delete',
    ];

    /**
     * App and subscription events. These are NOT created through this API: you
     * tick them in the Partner Dashboard, and they arrive at your app's own
     * webhook URL. Listed here so you can route them by name.
     *
     * @see https://docs.zid.sa/subscription-and-app-events-2490915m0
     */
    public const APP_EVENTS = [
        'app.market.application.authorized',
        'app.market.application.install',
        'app.market.application.uninstall',
        'app.market.application.rated',
        'app.market.private.plan.request',
        'app.market.subscription.active',
        'app.market.subscription.warning',
        'app.market.subscription.suspended',
        'app.market.subscription.expired',
        'app.market.subscription.renew',
        'app.market.subscription.upgrade',
        'app.market.subscription.refunded',
        'app.market.subscription.usage_based.payment_success',
        'app.market.subscription.usage_based.payment_failure',
    ];

    /** Condition keys Zid accepts, and only on order.create and order.status.update. */
    public const CONDITION_KEYS = ['delivery_option_id', 'status', 'payment_method'];

    public function __construct(ZidClient $client, protected string $defaultOriginalId = '')
    {
        parent::__construct($client);
    }

    /**
     * GET /managers/webhooks (scope third_webhook_read)
     *
     * @return array<string, mixed>
     */
    public function list(): array
    {
        return $this->client->get('managers/webhooks');
    }

    /**
     * POST /managers/webhooks (scope third_webhook_write)
     *
     * original_id is "a unique identifier for the app that created this
     * webhook". Zid's examples use the app's numeric ID. Pass it, or set
     * ZID_APP_ID (zid.app_id) and leave it null.
     *
     * Conditions only work for order.create and order.status.update
     * (keys: delivery_option_id, status, payment_method).
     *
     * @param  array<string, mixed>  $conditions
     * @return array<string, mixed>
     */
    public function create(
        string $event,
        string $targetUrl,
        ?string $originalId = null,
        array $conditions = [],
        ?string $username = null,
        ?string $password = null,
    ): array {
        $payload = [
            'event' => $event,
            'target_url' => $targetUrl,
            'original_id' => $this->originalId($originalId),
        ];

        if ($conditions !== []) {
            $payload['conditions'] = $conditions;
        }

        if ($username !== null) {
            $payload['username'] = $username;
        }

        if ($password !== null) {
            $payload['password'] = $password;
        }

        return $this->client->post('managers/webhooks', $payload);
    }

    /**
     * DELETE /managers/webhooks?original_id=...
     *
     * @return array<string, mixed>
     */
    public function delete(?string $originalId = null): array
    {
        return $this->client->delete('managers/webhooks', [
            'original_id' => $this->originalId($originalId),
        ]);
    }

    /**
     * GET /managers/webhooks/health-summary (scope third_webhook_read):
     * counts of healthy, degraded and broken webhooks for this store.
     *
     * @return array<string, mixed>
     */
    public function healthSummary(): array
    {
        return $this->client->get('managers/webhooks/health-summary');
    }

    /**
     * GET /managers/webhooks/broken (scope third_webhook_read). A broken
     * webhook receives no events until it is recovered.
     *
     * @return array<string, mixed>
     */
    public function broken(): array
    {
        return $this->client->get('managers/webhooks/broken');
    }

    /**
     * POST /managers/webhooks/broken/recover (scope third_webhook_write).
     *
     * Zid replaces each broken webhook with a new one pointing at a new URL, so
     * the same target_url cannot be reused. Partial success is possible.
     *
     * @param  list<array{broken_webhook_id: string, target_url: string}>  $webhooks
     * @return array<string, mixed>
     */
    public function recover(array $webhooks): array
    {
        return $this->client->post('managers/webhooks/broken/recover', ['webhooks' => $webhooks]);
    }

    protected function originalId(?string $originalId): string
    {
        $id = $originalId ?? $this->defaultOriginalId;

        if ($id === '') {
            throw new InvalidArgumentException('Zid webhooks need an original_id: pass one or set ZID_APP_ID.');
        }

        return $id;
    }
}
