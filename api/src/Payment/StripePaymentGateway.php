<?php

namespace App\Payment;

use App\Entity\Registration;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(
        #[Autowire('%env(STRIPE_SECRET_KEY)%')]
        private readonly string $secretKey,
    ) {
    }

    public function createCheckoutSession(Registration $registration, string $successUrl, string $cancelUrl): array
    {
        $event = $registration->getEvent();
        if (null === $event) {
            throw new \InvalidArgumentException('Registration has no event.');
        }

        $stripe = new StripeClient($this->secretKey);
        $session = $stripe->checkout->sessions->create([
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $registration->getId(),
            'customer_email' => $registration->getUser()?->getEmail(),
            'metadata' => [
                'registration_id' => (string) $registration->getId(),
                'event_id' => (string) $event->getId(),
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $event->getPriceCents(),
                    'product_data' => [
                        'name' => $event->getTitle(),
                    ],
                ],
            ]],
        ]);

        if (!$session instanceof Session || null === $session->url || null === $session->id) {
            throw new \RuntimeException('Stripe checkout session is invalid.');
        }

        return ['url' => $session->url, 'sessionId' => $session->id];
    }
}
