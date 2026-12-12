<?php

namespace App\Services\Notifications;

use RuntimeException;

/** The notification provider answered and refused the message (HTTP status kept for the retry decision). */
final class ProviderRejected extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
