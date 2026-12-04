<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class RegistrationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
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
            return $this->em->wrapInTransaction(function () use ($data, $user, $event): Registration {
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
                $data->setStatus(Registration::STATUS_CONFIRMED);
                $data->setCreatedAt(new \DateTimeImmutable());

                $this->em->persist($data);
                $this->em->flush();

                return $data;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Vous êtes déjà inscrit à cet événement.');
        }
    }
}
