<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg;

use Psr\Http\Message\ResponseInterface;

/**
 * The `RateLimit-*` headers of a response: the current window of the rate limit policy.
 */
final class RateLimit
{
    /**
     * @param int $limit requests allowed in the current window
     * @param int $remaining requests left in the current window
     * @param int $resetSeconds seconds until the current window resets
     */
    public function __construct(
        public readonly int $limit,
        public readonly int $remaining,
        public readonly int $resetSeconds,
    ) {
    }

    /**
     * Returns null unless the response carries all three headers as whole numbers.
     */
    public static function fromResponse(ResponseInterface $response): ?self
    {
        $limit = self::intHeader($response, 'RateLimit-Limit');
        $remaining = self::intHeader($response, 'RateLimit-Remaining');
        $reset = self::intHeader($response, 'RateLimit-Reset');

        if ($limit === null || $remaining === null || $reset === null) {
            return null;
        }

        return new self($limit, $remaining, $reset);
    }

    private static function intHeader(ResponseInterface $response, string $name): ?int
    {
        $value = trim($response->getHeaderLine($name));

        return preg_match('/^\d+$/', $value) === 1 ? (int) $value : null;
    }
}
