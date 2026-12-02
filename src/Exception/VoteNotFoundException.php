<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Raised when a vote cannot be found for a PIN, or the stored file is corrupt.
 */
final class VoteNotFoundException extends \RuntimeException
{
}
