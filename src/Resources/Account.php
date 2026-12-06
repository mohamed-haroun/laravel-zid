<?php

namespace MohamedHaroun\Zid\Resources;

class Account extends Resource
{
    /**
     * GET /managers/account/me : the authenticated user's profile.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->client->get('managers/account/me');
    }

    /**
     * GET /managers/account/store : the active store's details.
     *
     * @return array<string, mixed>
     */
    public function store(): array
    {
        return $this->client->get('managers/account/store');
    }
}
