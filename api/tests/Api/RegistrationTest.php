<?php

namespace App\Tests\Api;

use App\Entity\Event;

final class RegistrationTest extends ApiTestCase
{
    private function createEvent(string $title = 'Atelier test', int $capacity = 10, string $startsAt = '+1 week'): Event
    {
        $event = (new Event())
            ->setTitle($title)
            ->setLocation('Salle 101')
            ->setCapacity($capacity)
            ->setStartsAt(new \DateTimeImmutable($startsAt));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    public function testRegistrationIsRejectedWhenEventIsFull(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent('Complet', 1);

        $this->createAuthenticatedClient('alice@eventflow.test')->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $bob = $this->createAuthenticatedClient('bob@eventflow.test');
        $bob->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $response = $bob->getResponse()->toArray(false);
        $this->assertStringContainsString('complet', (string) ($response['detail'] ?? $response['hydra:description'] ?? $response['message'] ?? ''));
    }

    public function testUserCannotSeeRegistrationsOfOthers(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent();

        $this->createAuthenticatedClient('alice@eventflow.test')->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $client = $this->createAuthenticatedClient('bob@eventflow.test');
        $client->request('GET', '/api/registrations');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['totalItems' => 0]);
    }
}
