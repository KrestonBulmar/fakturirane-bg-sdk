<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Internal;

use Closure;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use KrestonBulmar\FakturiraneBg\Exception\ApiException;
use KrestonBulmar\FakturiraneBg\Exception\AuthenticationException;
use KrestonBulmar\FakturiraneBg\Exception\ConflictException;
use KrestonBulmar\FakturiraneBg\Exception\FieldError;
use KrestonBulmar\FakturiraneBg\Exception\ForbiddenException;
use KrestonBulmar\FakturiraneBg\Exception\NotFoundException;
use KrestonBulmar\FakturiraneBg\Exception\RateLimitException;
use KrestonBulmar\FakturiraneBg\Exception\ServerException;
use KrestonBulmar\FakturiraneBg\Exception\TransportException;
use KrestonBulmar\FakturiraneBg\Exception\ValidationException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Turns failures into typed exceptions: HTTP failures into ApiException subclasses,
 * missing responses into TransportException.
 *
 * @internal
 */
final class FailureMiddleware
{
    /** @var array<string, class-string<ApiException>> */
    private const BY_KIND = [
        'malformed_request' => ValidationException::class,
        'validation' => ValidationException::class,
        'unauthenticated' => AuthenticationException::class,
        'forbidden' => ForbiddenException::class,
        'not_found' => NotFoundException::class,
        'conflict' => ConflictException::class,
        'rate_limited' => RateLimitException::class,
        'unavailable' => ServerException::class,
        'internal' => ServerException::class,
    ];

    /** @var array<int, class-string<ApiException>> */
    private const BY_STATUS = [
        400 => ValidationException::class,
        401 => AuthenticationException::class,
        403 => ForbiddenException::class,
        404 => NotFoundException::class,
        409 => ConflictException::class,
        422 => ValidationException::class,
        429 => RateLimitException::class,
    ];

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            /** @var PromiseInterface $promise */
            $promise = $handler($request, $options);

            return $promise->then(
                static function (ResponseInterface $response): ResponseInterface {
                    if ($response->getStatusCode() >= 400) {
                        throw self::toException($response);
                    }

                    return $response;
                },
                static function (mixed $reason): PromiseInterface {
                    if ($reason instanceof TransferException) {
                        $reason = new TransportException($reason->getMessage(), 0, $reason);
                    }

                    return Create::rejectionFor($reason);
                },
            );
        };
    }

    public static function toException(ResponseInterface $response): ApiException
    {
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getBody(), true);
        $body = is_array($body) ? $body : [];

        $kind = self::stringOrNull($body['kind'] ?? null);
        $class = self::BY_KIND[$kind ?? '']
            ?? self::BY_STATUS[$status]
            ?? ($status >= 500 ? ServerException::class : ApiException::class);
        $bodyRetryAfter = $body['retry_after'] ?? null;
        $retryAfter = RetryAfter::seconds($response) ?? (is_int($bodyRetryAfter) ? $bodyRetryAfter : null);

        return new $class(
            self::stringOrNull($body['error'] ?? null) ?? sprintf('HTTP %d %s', $status, $response->getReasonPhrase()),
            $status,
            $kind,
            self::stringOrNull($body['error_code'] ?? null),
            self::fieldErrors($body['errors'] ?? null),
            self::stringOrNull($body['trace_reference'] ?? null),
            $retryAfter,
            self::details($body['details'] ?? null),
            $response,
        );
    }

    /**
     * @return list<FieldError>
     */
    private static function fieldErrors(mixed $errors): array
    {
        if (!is_array($errors)) {
            return [];
        }

        $fieldErrors = [];

        foreach ($errors as $error) {
            if (!is_array($error)) {
                continue;
            }

            $fieldErrors[] = new FieldError(
                self::stringOrNull($error['field'] ?? null) ?? '',
                self::stringOrNull($error['message'] ?? null) ?? '',
                self::stringOrNull($error['code'] ?? null),
            );
        }

        return $fieldErrors;
    }

    /**
     * @return array<string, bool|int|float|string|null>
     */
    private static function details(mixed $details): array
    {
        if (!is_array($details)) {
            return [];
        }

        $scalars = [];

        foreach ($details as $key => $value) {
            if ($value === null || is_scalar($value)) {
                $scalars[(string) $key] = $value;
            }
        }

        return $scalars;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
