<?php

namespace App\Support;

use Illuminate\Support\Str;

final class MasksEmail
{
    /** "jan.peeters@example.com" -> "j**********@example.com" */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).str_repeat('*', max(Str::length($local) - 1, 1)).'@'.$domain;
    }
}
