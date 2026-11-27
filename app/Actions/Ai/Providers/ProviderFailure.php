<?php

namespace App\Actions\Ai\Providers;

use RuntimeException;

class ProviderFailure extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
