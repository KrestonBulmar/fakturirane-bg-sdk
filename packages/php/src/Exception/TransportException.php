<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Exception;

use RuntimeException;

/**
 * No response was received (connection failure, timeout, TLS error).
 *
 * A write may or may not have been saved: repeat it with the same operation key.
 */
final class TransportException extends RuntimeException
{
}
