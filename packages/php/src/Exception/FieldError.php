<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * One field violation from a validation failure (`errors[]` in the failure body).
 */
final class FieldError
{
    public function __construct(
        public readonly string $field,
        public readonly string $message,
        public readonly ?string $code = null,
    ) {
    }
}
