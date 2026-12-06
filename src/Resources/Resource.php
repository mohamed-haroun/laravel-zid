<?php

namespace MohamedHaroun\Zid\Resources;

use MohamedHaroun\Zid\ZidClient;

abstract class Resource
{
    public function __construct(protected ZidClient $client)
    {
    }
}
