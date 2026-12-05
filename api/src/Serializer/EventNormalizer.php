<?php

namespace App\Serializer;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class EventNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const ALREADY_CALLED = 'EVENT_NORMALIZER_ALREADY_CALLED';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    /** @param Event $object */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $context[self::ALREADY_CALLED] = true;

        $activeCount = (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(Registration::class, 'r')
            ->where('r.event = :event')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('event', $object)
            ->setParameter('statuses', Registration::ACTIVE_STATUSES)
            ->getQuery()
            ->getSingleScalarResult();

        $object->setRemainingSpots(max(0, $object->getCapacity() - $activeCount));

        $user = $this->security->getUser();
        if ($user instanceof User) {
            $myRegistration = $this->em->createQueryBuilder()
                ->select('r.id, r.status')
                ->from(Registration::class, 'r')
                ->where('r.event = :event')
                ->andWhere('r.user = :user')
                ->andWhere('r.status IN (:statuses)')
                ->setParameter('event', $object)
                ->setParameter('user', $user)
                ->setParameter('statuses', Registration::ACTIVE_STATUSES)
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();

            $object->setMyRegistrationId(isset($myRegistration['id']) ? (int) $myRegistration['id'] : null);
            $object->setMyRegistrationStatus($myRegistration['status'] ?? null);
        } else {
            $object->setMyRegistrationId(null);
            $object->setMyRegistrationStatus(null);
        }

        return $this->normalizer->normalize($object, $format, $context);
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Event && !($context[self::ALREADY_CALLED] ?? false);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Event::class => false];
    }
}
