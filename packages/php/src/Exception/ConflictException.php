<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

/**
 * Operation key reused with a different body, or a newer revision exists (409).
 */
final class ConflictException extends ApiException
{
}
