<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * A rate limit was reached (429); retryAfter says how long to wait.
 */
final class RateLimitException extends ApiException
{
}
