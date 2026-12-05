<?php

namespace App\MessageHandler;

use App\Entity\Registration;
use App\Entity\Ticket;
use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use App\Repository\TicketRepository;
use App\Service\TicketPdfGenerator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Part\DataPart;

#[AsMessageHandler]
final class GenerateTicketHandler
{
    public function __construct(
        private readonly RegistrationRepository $registrations,
        private readonly TicketRepository $tickets,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly TicketPdfGenerator $pdfGenerator,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        $registration = $this->registrations->find($message->registrationId);
        if (!$registration instanceof Registration) {
            $this->logger?->warning('GenerateTicket: registration not found', ['registration_id' => $message->registrationId]);

            return;
        }

        if (!in_array($registration->getStatus(), [Registration::STATUS_CONFIRMED, Registration::STATUS_PAID], true)) {
            $this->logger?->info('GenerateTicket: registration not confirmed, skipping', [
                'registration_id' => $registration->getId(),
                'status' => $registration->getStatus(),
            ]);

            return;
        }

        $ticket = $this->tickets->findOneBy(['registration' => $registration]);
        if (!$ticket instanceof Ticket) {
            $ticket = (new Ticket())
                ->setRegistration($registration)
                ->setCode($this->generateCode());

            $this->em->persist($ticket);
            try {
                $this->em->flush();
            } catch (UniqueConstraintViolationException) {
                // Course concurrente / retry : on recharge le billet existant.
                $this->em->clear();
                $registration = $this->registrations->find($message->registrationId);
                if (!$registration instanceof Registration) {
                    return;
                }
                $ticket = $this->tickets->findOneBy(['registration' => $registration]);
                if (!$ticket instanceof Ticket) {
                    throw new \RuntimeException('Ticket creation conflicted but no ticket found.');
                }
            }
        }

        $pdf = $this->pdfGenerator->generate($registration, $ticket);

        $event = $registration->getEvent();
        $user = $registration->getUser();
        if (null === $event || null === $user || null === $user->getEmail()) {
            throw new \RuntimeException('Registration is missing event or user.');
        }

        $email = (new TemplatedEmail())
            ->from('no-reply@eventflow.test')
            ->to($user->getEmail())
            ->subject(sprintf('Votre billet - %s', $event->getTitle()))
            ->htmlTemplate('emails/ticket.html.twig')
            ->context([
                'event' => $event,
                'registration' => $registration,
                'ticket' => $ticket,
            ])
            ->addPart(new DataPart($pdf, sprintf('billet-%s.pdf', $ticket->getCode()), 'application/pdf'));

        $this->mailer->send($email);
    }

    private function generateCode(): string
    {
        // UUID v4, non devinable.
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0F) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
