<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;

final class StripeWebhookTest extends ApiTestCase
{
    private string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = 'whsec_test_secret';
        $_SERVER['STRIPE_WEBHOOK_SECRET'] = $this->secret;
        $_ENV['STRIPE_WEBHOOK_SECRET'] = $this->secret;
        putenv('STRIPE_WEBHOOK_SECRET='.$this->secret);
    }

    public function testWebhookRejectsInvalidSignature(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/webhooks/stripe', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => 't=1,v1=invalid',
            ],
            'body' => '{"id":"evt_test","type":"checkout.session.completed"}',
        ]);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testWebhookMarksRegistrationAsPaid(): void
    {
        $user = $this->createUser('buyer@eventflow.test');
        $event = $this->createPaidEvent('Concert', 1500);
        $registration = $this->createPendingRegistration($user, $event);

        $payload = $this->payload('evt_paid_1', $registration);
        $signature = $this->sign($payload);

        $client = static::createClient();
        $client->request('POST', '/api/webhooks/stripe', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => $signature,
            ],
            'body' => $payload,
        ]);

        $this->assertResponseIsSuccessful();

        $this->em->clear();
        $reloaded = $this->em->getRepository(Registration::class)->find($registration->getId());
        $this->assertNotNull($reloaded);
        $this->assertSame(Registration::STATUS_PAID, $reloaded->getStatus());
    }

    public function testWebhookIsIdempotent(): void
    {
        $user = $this->createUser('buyer2@eventflow.test');
        $event = $this->createPaidEvent('Concert 2', 1500);
        $registration = $this->createPendingRegistration($user, $event);

        $payload = $this->payload('evt_paid_idem', $registration);
        $signature = $this->sign($payload);

        $client = static::createClient();
        $client->request('POST', '/api/webhooks/stripe', [
            'headers' => ['Content-Type' => 'application/json', 'Stripe-Signature' => $signature],
            'body' => $payload,
        ]);
        $this->assertResponseIsSuccessful();

        $client->request('POST', '/api/webhooks/stripe', [
            'headers' => ['Content-Type' => 'application/json', 'Stripe-Signature' => $signature],
            'body' => $payload,
        ]);
        $this->assertResponseIsSuccessful();

        $this->em->clear();
        $reloaded = $this->em->getRepository(Registration::class)->find($registration->getId());
        $this->assertSame(Registration::STATUS_PAID, $reloaded->getStatus());
    }

    private function createPaidEvent(string $title, int $priceCents): Event
    {
        $event = (new Event())
            ->setTitle($title)
            ->setLocation('Salle')
            ->setCapacity(10)
            ->setPriceCents($priceCents)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    private function createPendingRegistration(User $user, Event $event): Registration
    {
        $registration = (new Registration())
            ->setUser($user)
            ->setEvent($event)
            ->setStatus(Registration::STATUS_PENDING_PAYMENT)
            ->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($registration);
        $this->em->flush();

        return $registration;
    }

    private function payload(string $eventId, Registration $registration): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_123',
                    'object' => 'checkout.session',
                    'client_reference_id' => (string) $registration->getId(),
                    'metadata' => [
                        'registration_id' => (string) $registration->getId(),
                        'event_id' => (string) $registration->getEvent()?->getId(),
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function sign(string $payload): string
    {
        $timestamp = time();
        $signedPayload = $timestamp.'.'.$payload;
        $signature = hash_hmac('sha256', $signedPayload, $this->secret);

        return sprintf('t=%d,v1=%s', $timestamp, $signature);
    }
}
