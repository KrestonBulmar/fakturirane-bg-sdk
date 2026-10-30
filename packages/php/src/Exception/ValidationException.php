<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * Malformed request (400) or field validation failure (422); see errors.
 */
final class ValidationException extends ApiException
{
}
