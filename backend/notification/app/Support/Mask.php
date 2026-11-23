<?php

namespace App\Support;

/** ADR-012: personal data never appears in full in logs. */
final class Mask
{
    /** maria@exemplo.com -> m***@exemplo.com */
    public static function email(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
