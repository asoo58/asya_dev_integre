<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Message\GenerateTicket;
use App\Payment\PaymentGateway;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

final class RegistrationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly PaymentGateway $paymentGateway,
        private readonly MessageBusInterface $bus,
        #[Autowire('%env(FRONT_URL)%')]
        private readonly string $frontUrl,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Registration
    {
        \assert($data instanceof Registration);

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException('Utilisateur invalide.');
        }

        $event = $data->getEvent();
        if (!$event instanceof Event || null === $event->getId()) {
            throw new UnprocessableEntityHttpException('Événement invalide.');
        }

        try {
            $registration = $this->em->wrapInTransaction(function () use ($data, $user, $event): Registration {
                $lockedEvent = $this->em->find(Event::class, $event->getId(), LockMode::PESSIMISTIC_WRITE);
                if (!$lockedEvent instanceof Event) {
                    throw new UnprocessableEntityHttpException('Événement introuvable.');
                }

                if (null === $lockedEvent->getStartsAt() || $lockedEvent->getStartsAt() <= new \DateTimeImmutable()) {
                    throw new UnprocessableEntityHttpException('Impossible de s’inscrire à un événement passé.');
                }

                $alreadyRegistered = (int) $this->em->createQueryBuilder()
                    ->select('COUNT(r.id)')
                    ->from(Registration::class, 'r')
                    ->where('r.user = :user')
                    ->andWhere('r.event = :event')
                    ->andWhere('r.status IN (:statuses)')
                    ->setParameter('user', $user)
                    ->setParameter('event', $lockedEvent)
                    ->setParameter('statuses', Registration::ACTIVE_STATUSES)
                    ->getQuery()
                    ->getSingleScalarResult();

                if ($alreadyRegistered > 0) {
                    throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
                }

                $activeCount = (int) $this->em->createQueryBuilder()
                    ->select('COUNT(r.id)')
                    ->from(Registration::class, 'r')
                    ->where('r.event = :event')
                    ->andWhere('r.status IN (:statuses)')
                    ->setParameter('event', $lockedEvent)
                    ->setParameter('statuses', Registration::ACTIVE_STATUSES)
                    ->getQuery()
                    ->getSingleScalarResult();

                if ($activeCount >= $lockedEvent->getCapacity()) {
                    throw new UnprocessableEntityHttpException('Cet événement est complet.');
                }

                $data->setUser($user);
                $data->setEvent($lockedEvent);
                $data->setStatus($lockedEvent->isFree() ? Registration::STATUS_CONFIRMED : Registration::STATUS_PENDING_PAYMENT);
                $data->setCreatedAt(new \DateTimeImmutable());

                $this->em->persist($data);
                $this->em->flush();

                return $data;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
        }

        if (Registration::STATUS_PENDING_PAYMENT === $registration->getStatus()) {
            $this->createCheckout($registration);
        } else {
            $this->dispatchTicketGeneration($registration);
        }

        return $registration;
    }

    private function createCheckout(Registration $registration): void
    {
        $event = $registration->getEvent();
        if (null === $event) {
            throw new UnprocessableEntityHttpException('Événement invalide.');
        }

        $baseUrl = rtrim($this->frontUrl, '/');
        $successUrl = $baseUrl.'/payment/success?registrationId='.$registration->getId().'&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = $baseUrl.'/payment/cancel?registrationId='.$registration->getId();

        try {
            $session = $this->paymentGateway->createCheckoutSession($registration, $successUrl, $cancelUrl);
            $registration->setCheckoutUrl($session['url']);
        } catch (\Throwable $e) {
            $this->logger?->error('Stripe checkout creation failed', [
                'registration_id' => $registration->getId(),
                'exception' => $e,
            ]);

            // On annule la réservation pending pour ne pas bloquer la jauge en cas d'erreur Stripe.
            $this->em->remove($registration);
            $this->em->flush();

            throw new ServiceUnavailableHttpException(null, 'Le paiement est temporairement indisponible. Veuillez réessayer.');
        }
    }

    private function dispatchTicketGeneration(Registration $registration): void
    {
        if (null === $registration->getId()) {
            return;
        }

        try {
            $this->bus->dispatch(new GenerateTicket($registration->getId()));
        } catch (\Throwable $e) {
            // L'inscription est deja confirmee (source de verite). On ne casse pas la requete HTTP
            // si RabbitMQ/Messenger est indisponible ; le ticket pourra etre regenere via rattrapage.
            $this->logger?->error('Ticket generation dispatch failed', [
                'registration_id' => $registration->getId(),
                'exception' => $e,
            ]);
        }
    }
}
