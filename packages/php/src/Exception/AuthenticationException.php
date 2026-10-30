<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * The token is missing, invalid, expired or revoked (401).
 */
final class AuthenticationException extends ApiException
{
}
