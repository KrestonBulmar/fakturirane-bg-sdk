<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg;

/**
 * Generates operation keys (UUID v4) for idempotent writes.
 *
 * Keep the key of a write you may need to repeat: sending the same body with the
 * same key returns the document already saved instead of saving it again.
 */
final class OperationKey
{
    public static function generate(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
