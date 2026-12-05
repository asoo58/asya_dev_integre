<?php

namespace App\Controller;

use App\Entity\Registration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationCancelPendingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/registrations/{id}/cancel-pending', name: 'registration_cancel_pending', methods: ['POST'])]
    public function __invoke(int $id): JsonResponse
    {
        $registration = $this->em->getRepository(Registration::class)->find($id);
        if (null === $registration) {
            return new JsonResponse(['status' => 'ok']);
        }

        $user = $this->getUser();
        if (null === $user || $registration->getUser() !== $user) {
            return new JsonResponse(['detail' => 'Accès refusé.'], Response::HTTP_FORBIDDEN);
        }

        if (Registration::STATUS_PENDING_PAYMENT !== $registration->getStatus()) {
            // Déjà payé/confirmé/annulé : on ne touche pas (idempotent).
            return new JsonResponse(['status' => 'ignored']);
        }

        $this->em->remove($registration);
        $this->em->flush();

        return new JsonResponse(['status' => 'cancelled']);
    }
}
