<?php

namespace ZarulIzham\DuitNowQR\Exceptions;

use InvalidArgumentException;

class InvalidProfile extends InvalidArgumentException
{
    public static function missing(string $profile, array $keys): self
    {
        return new self("DuitNow QR profile [$profile] is missing: ".implode(', ', $keys).'.');
    }
}
