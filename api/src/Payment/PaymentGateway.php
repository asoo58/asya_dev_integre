<?php

namespace App\Payment;

use App\Entity\Registration;

interface PaymentGateway
{
    /**
     * @return array{url: string, sessionId: string}
     */
    public function createCheckoutSession(Registration $registration, string $successUrl, string $cancelUrl): array;
}
