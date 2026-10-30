<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * A request refused by the API. Subclasses identify the failure family; the
 * properties carry the common failure body of the API.
 */
class ApiException extends RuntimeException
{
    /**
     * @param list<FieldError> $errors
     * @param array<string, bool|int|float|string|null> $details
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $kind,
        public readonly ?string $errorCode,
        public readonly array $errors,
        public readonly ?string $traceReference,
        public readonly ?int $retryAfter,
        public readonly array $details,
        public readonly ResponseInterface $response,
    ) {
        parent::__construct($message, $statusCode);
    }
}
