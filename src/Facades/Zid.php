<?php

namespace MohamedHaroun\Zid\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \MohamedHaroun\Zid\Auth\OAuth oauth()
 * @method static \MohamedHaroun\Zid\ZidClient connect(string $authorization, string $managerToken, ?string $storeId = null)
 * @method static \MohamedHaroun\Zid\ZidClient connectWith(\MohamedHaroun\Zid\Auth\TokenSet $tokens, ?string $storeId = null)
 * @method static \MohamedHaroun\Zid\ZidClient forStore(string $storeId)
 *
 * @see \MohamedHaroun\Zid\Zid
 */
class Zid extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \MohamedHaroun\Zid\Zid::class;
    }
}
