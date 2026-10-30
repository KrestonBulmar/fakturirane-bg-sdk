<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg;

use Closure;
use InvalidArgumentException;

/**
 * Bounds the automatic retries of 429 and 503 responses.
 *
 * Only replay-safe requests are retried: reads (GET, HEAD), and writes whose body carries an
 * operation key for everything it saves. The client waits for `Retry-After`, or
 * $defaultDelaySeconds when it is missing. A wait that would take the summed waits of one call
 * beyond $maxTotalDelaySeconds is not taken; the failure is thrown with its retryAfter.
 */
final class RetryPolicy
{
    /** @var Closure(float): void */
    public readonly Closure $sleep;

    /**
     * @param int $maxAttempts total attempts including the first one (1 disables retries)
     * @param float $maxTotalDelaySeconds upper bound for the summed waits of one call
     * @param float $defaultDelaySeconds wait used when a refused response carries no `Retry-After`
     * @param (callable(float): void)|null $sleep waits the given seconds; replaceable for tests
     */
    public function __construct(
        public readonly int $maxAttempts = 3,
        public readonly float $maxTotalDelaySeconds = 30.0,
        public readonly float $defaultDelaySeconds = 1.0,
        ?callable $sleep = null,
    ) {
        if ($maxAttempts < 1) {
            throw new InvalidArgumentException('maxAttempts must be at least 1.');
        }

        if ($maxTotalDelaySeconds < 0 || $defaultDelaySeconds < 0) {
            throw new InvalidArgumentException('Retry delays must not be negative.');
        }

        $this->sleep = $sleep !== null
            ? Closure::fromCallable($sleep)
            : static function (float $seconds): void {
                usleep((int) round($seconds * 1_000_000));
            };
    }

    public static function disabled(): self
    {
        return new self(maxAttempts: 1);
    }
}
