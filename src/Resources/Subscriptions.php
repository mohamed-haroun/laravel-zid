<?php

namespace MohamedHaroun\Zid\Resources;

/**
 * The merchant's subscription to your app.
 *
 * Events tell you something changed; this endpoint tells you what the state is
 * now. Zid's own guidance is to use both: treat a subscription event as a
 * prompt to call this endpoint and update your record.
 *
 * @see https://docs.zid.sa/subscription-and-app-events-2490915m0
 */
class Subscriptions extends Resource
{
    /**
     * GET /market/app/subscription (scope third_subscription_read).
     *
     * @return array<string, mixed>
     */
    public function current(): array
    {
        return $this->client->get('market/app/subscription');
    }
}
