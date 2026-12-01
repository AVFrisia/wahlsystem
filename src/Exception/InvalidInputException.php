<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Raised when user input is missing, malformed or out of range.
 *
 * Controller code maps this to a 400 response instead of a stack trace.
 */
final class InvalidInputException extends \RuntimeException
{
}
