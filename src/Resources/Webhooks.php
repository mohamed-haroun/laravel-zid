<?php

namespace MohamedHaroun\Zid\Resources;

use InvalidArgumentException;
use MohamedHaroun\Zid\ZidClient;

class Webhooks extends Resource
{
    /**
     * Events listed on https://docs.zid.sa/webhooks
     */
    public const EVENTS = [
        'order.create', 'order.status.update', 'order.payment_status.update',
        'product.create', 'product.update', 'product.publish', 'product.delete',
        'abandoned_cart.created', 'abandoned_cart.completed',
        'customer.create', 'customer.update', 'customer.merchant.update', 'customer.login',
        'category.create', 'category.update', 'category.delete',
    ];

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

    protected function originalId(?string $originalId): string
    {
        $id = $originalId ?? $this->defaultOriginalId;

        if ($id === '') {
            throw new InvalidArgumentException('Zid webhooks need an original_id: pass one or set ZID_APP_ID.');
        }

        return $id;
    }
}
