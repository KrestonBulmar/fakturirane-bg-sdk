<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Internal;

use Psr\Http\Message\RequestInterface;
use stdClass;

/**
 * Reads a JSON object request body without disturbing the stream.
 *
 * Objects are decoded as stdClass so that re-encoding keeps `{}` and `[]` apart.
 *
 * @internal
 */
final class JsonBody
{
    public static function decodeObject(RequestInterface $request): ?stdClass
    {
        $stream = $request->getBody();

        if (!$stream->isSeekable()) {
            return null;
        }

        $contents = (string) $stream;
        $stream->rewind();

        if ($contents === '') {
            return null;
        }

        $decoded = json_decode($contents, false, 512, JSON_BIGINT_AS_STRING);

        return $decoded instanceof stdClass ? $decoded : null;
    }

    public static function hasOperationKey(mixed $value): bool
    {
        return $value instanceof stdClass
            && isset($value->operationKey)
            && is_string($value->operationKey)
            && $value->operationKey !== '';
    }
}
