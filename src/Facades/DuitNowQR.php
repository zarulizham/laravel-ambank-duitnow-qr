<?php

namespace ZarulIzham\DuitNowQR\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \ZarulIzham\DuitNowQR\DuitNowQR
 *
 * @method static void auth(callable $callback)
 * @method static \ZarulIzham\DuitNowQR\DuitNowQR profile(?string $profile)
 */
class DuitNowQR extends Facade
{
    protected static function getFacadeAccessor()
    {
        return \ZarulIzham\DuitNowQR\DuitNowQR::class;
    }
}
