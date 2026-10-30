<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * The token or its owner lacks the right for this action (403).
 */
final class ForbiddenException extends ApiException
{
}
