<?php

namespace App\Support;

final class PublicRegistration
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
