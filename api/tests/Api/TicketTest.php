<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\Ticket;
use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;
use App\Repository\RegistrationRepository;
use App\Repository\TicketRepository;
use App\Service\TicketPdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

final class TicketTest extends ApiTestCase
{
    public function testConfirmedRegistrationDispatchesTicketMessage(): void
    {
        $event = (new Event())
            ->setTitle('Conf gratuite')
            ->setLocation('Salle A')
            ->setCapacity(10)
            ->setPriceCents(0)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        $this->createUser('buyer-ticket@eventflow.test');
        $client = $this->createAuthenticatedClient('buyer-ticket@eventflow.test');

        $client->request('POST', '/api/registrations', [
            'json' => [
                'event' => '/api/events/'.$event->getId(),
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $transport = static::getContainer()->get('messenger.transport.async');
        $messages = $transport->getSent();
        $this->assertCount(1, $messages);

        $message = $messages[0]->getMessage();
        $this->assertInstanceOf(GenerateTicket::class, $message);
        $this->assertIsInt($message->registrationId);
    }

    public function testGenerateTicketHandlerCreatesPdfAndSendsMailWithAttachment(): void
    {
        $user = $this->createUser('ticket-handler@eventflow.test');
        $event = (new Event())
            ->setTitle('Atelier PDF')
            ->setLocation('Salle B')
            ->setCapacity(10)
            ->setPriceCents(0)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);

        $registration = (new Registration())
            ->setUser($user)
            ->setEvent($event)
            ->setStatus(Registration::STATUS_CONFIRMED)
            ->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($registration);
        $this->em->flush();

        $mailer = new class implements MailerInterface {
            /** @var RawMessage[] */
            public array $sent = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };

        $handler = new GenerateTicketHandler(
            static::getContainer()->get(RegistrationRepository::class),
            static::getContainer()->get(TicketRepository::class),
            static::getContainer()->get(EntityManagerInterface::class),
            $mailer,
            static::getContainer()->get(TicketPdfGenerator::class),
        );

        $handler(new GenerateTicket($registration->getId()));

        $this->em->clear();
        $ticket = static::getContainer()->get(TicketRepository::class)->findOneBy(['registration' => $registration->getId()]);
        $this->assertInstanceOf(Ticket::class, $ticket);
        $this->assertNotEmpty($ticket->getCode());

        $this->assertCount(1, $mailer->sent);
        $email = $mailer->sent[0];
        $this->assertInstanceOf(TemplatedEmail::class, $email);

        $attachments = $email->getAttachments();
        $this->assertCount(1, $attachments);
        $body = $attachments[0]->getBody();
        $this->assertIsString($body);
        $this->assertNotSame('', $body);
        $this->assertStringStartsWith('%PDF', $body);
    }
}
