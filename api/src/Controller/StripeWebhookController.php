<?php

namespace App\Controller;

use App\Entity\ProcessedStripeEvent;
use App\Entity\Registration;
use App\Message\GenerateTicket;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final class StripeWebhookController extends AbstractController
{
    public function __construct(
        #[Autowire('%env(STRIPE_WEBHOOK_SECRET)%')]
        private readonly string $webhookSecret,
        private readonly EntityManagerInterface $em,
        private readonly RegistrationRepository $registrations,
        private readonly MessageBusInterface $bus,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[Route('/api/webhooks/stripe', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $signature = (string) $request->headers->get('Stripe-Signature', '');
        $secret = '' !== $this->webhookSecret ? $this->webhookSecret : (string) (getenv('STRIPE_WEBHOOK_SECRET') ?: ($_ENV['STRIPE_WEBHOOK_SECRET'] ?? $_SERVER['STRIPE_WEBHOOK_SECRET'] ?? ''));

        if ('' === $secret || '' === $signature) {
            return new JsonResponse(['error' => 'Missing Stripe signature'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException $e) {
            $this->logger?->warning('Invalid Stripe webhook signature', ['exception' => $e]);

            return new JsonResponse(['error' => 'Invalid signature'], Response::HTTP_BAD_REQUEST);
        } catch (\UnexpectedValueException $e) {
            return new JsonResponse(['error' => 'Invalid payload'], Response::HTTP_BAD_REQUEST);
        }

        if ('checkout.session.completed' !== $event->type) {
            return new JsonResponse(['status' => 'ignored']);
        }

        $session = $event->data->object;
        $registrationId = isset($session->metadata->registration_id) ? (int) $session->metadata->registration_id : 0;
        if ($registrationId <= 0 && isset($session->client_reference_id)) {
            $registrationId = (int) $session->client_reference_id;
        }

        $shouldDispatchTicket = false;
        $registration = null;

        $this->em->beginTransaction();
        try {
            $existing = $this->em->getRepository(ProcessedStripeEvent::class)->findOneBy(['eventId' => $event->id]);
            if (null !== $existing) {
                $this->em->commit();

                return new JsonResponse(['status' => 'already_processed']);
            }

            $this->em->persist(new ProcessedStripeEvent($event->id));
            $this->em->flush();

            $registration = $this->registrations->find($registrationId);
            if (null !== $registration && Registration::STATUS_PENDING_PAYMENT === $registration->getStatus()) {
                $registration->setStatus(Registration::STATUS_PAID);
                $this->em->flush();
                $shouldDispatchTicket = true;
            }

            $this->em->commit();
        } catch (UniqueConstraintViolationException) {
            // Idempotence en cas de course concurrente sur le meme event Stripe.
            $this->em->rollback();
            $this->em->clear();

            return new JsonResponse(['status' => 'already_processed']);
        } catch (\Throwable $e) {
            $this->em->rollback();
            $this->logger?->error('Stripe webhook handling failed', ['exception' => $e, 'stripe_event' => $event->id ?? null]);

            return new JsonResponse(['error' => 'Webhook handling failed'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        if ($shouldDispatchTicket && null !== $registration?->getId()) {
            try {
                $this->bus->dispatch(new GenerateTicket($registration->getId()));
            } catch (\Throwable $e) {
                // Paiement deja confirme (source de verite). On ne fait pas echouer le webhook.
                $this->logger?->error('Ticket generation dispatch failed after payment', [
                    'registration_id' => $registration->getId(),
                    'stripe_event' => $event->id ?? null,
                    'exception' => $e,
                ]);
            }
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
