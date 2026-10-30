<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Internal;

use Psr\Http\Message\ResponseInterface;

/**
 * Parses `Retry-After` as delay seconds or as an HTTP date.
 *
 * @internal
 */
final class RetryAfter
{
    public static function seconds(ResponseInterface $response): ?int
    {
        $value = trim($response->getHeaderLine('Retry-After'));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : max(0, $timestamp - time());
    }
}
