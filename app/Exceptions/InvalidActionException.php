<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A button's stored payload cannot be turned into a command. Thrown by
 * CommandBuilder and surfaced to the tablet as a 422.
 */
class InvalidActionException extends RuntimeException {}
