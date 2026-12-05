<?php

namespace App\Message;

final class GenerateTicket
{
    public function __construct(
        public readonly int $registrationId,
    ) {
    }
}
