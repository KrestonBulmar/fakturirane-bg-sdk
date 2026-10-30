<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Internal;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use KrestonBulmar\FakturiraneBg\RetryPolicy;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Retries 429 and 503 responses of replay-safe requests within the retry policy: at most
 * maxAttempts attempts, each wait taken from `Retry-After` (or the default delay), and no wait
 * that would take the summed waits beyond maxTotalDelaySeconds.
 *
 * @internal
 */
final class RetryMiddleware
{
    private const RETRYABLE_STATUSES = [429, 503];
    private const SAFE_METHODS = ['GET', 'HEAD'];

    public function __construct(private readonly RetryPolicy $policy)
    {
    }

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            return $this->attempt($handler, $request, $options, self::isReplaySafe($request), 1, 0.0);
        };
    }

    /**
     * Reads are replay-safe; a write is replay-safe only when every document it
     * saves carries an operation key, so a repeat cannot save it twice.
     */
    public static function isReplaySafe(RequestInterface $request): bool
    {
        if (in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return true;
        }

        $body = JsonBody::decodeObject($request);

        if ($body === null) {
            return false;
        }

        if (JsonBody::hasOperationKey($body)) {
            return true;
        }

        if (!isset($body->documents) || !is_array($body->documents) || $body->documents === []) {
            return false;
        }

        foreach ($body->documents as $item) {
            if (!is_object($item) || !isset($item->document) || !JsonBody::hasOperationKey($item->document)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function attempt(
        callable $handler,
        RequestInterface $request,
        array $options,
        bool $replaySafe,
        int $attempt,
        float $waited,
    ): PromiseInterface {
        /** @var PromiseInterface $promise */
        $promise = $handler($request, $options);

        return $promise->then(
            function (ResponseInterface $response) use ($handler, $request, $options, $replaySafe, $attempt, $waited) {
                $delay = $replaySafe ? $this->delayBeforeRetry($response, $attempt, $waited) : null;

                if ($delay === null) {
                    return $response;
                }

                ($this->policy->sleep)($delay);

                if ($request->getBody()->isSeekable()) {
                    $request->getBody()->rewind();
                }

                return $this->attempt($handler, $request, $options, $replaySafe, $attempt + 1, $waited + $delay);
            },
        );
    }

    private function delayBeforeRetry(ResponseInterface $response, int $attempt, float $waited): ?float
    {
        if (!in_array($response->getStatusCode(), self::RETRYABLE_STATUSES, true)) {
            return null;
        }

        if ($attempt >= $this->policy->maxAttempts) {
            return null;
        }

        $retryAfter = RetryAfter::seconds($response);
        $delay = $retryAfter !== null ? (float) $retryAfter : $this->policy->defaultDelaySeconds;

        if ($waited + $delay > $this->policy->maxTotalDelaySeconds) {
            return null;
        }

        return $delay;
    }
}
