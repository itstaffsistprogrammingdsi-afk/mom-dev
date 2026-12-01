<?php

namespace App\Services\Tracko;

use RuntimeException;

class TrackoException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 502,
        public readonly ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }
}
