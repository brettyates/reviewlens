<?php

namespace App\Ai\Exceptions;

use RuntimeException;
use Throwable;

class AiCallFailed extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $aiCallId = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
