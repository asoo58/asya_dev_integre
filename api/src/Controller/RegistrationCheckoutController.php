<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Payment\PaymentGateway;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationCheckoutController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PaymentGateway $paymentGateway,
        #[Autowire('%env(FRONT_URL)%')]
        private readonly string $frontUrl,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[Route('/api/registrations/{id}/checkout', name: 'registration_checkout_retry', methods: ['POST'])]
    public function __invoke(int $id): JsonResponse
    {
        $registration = $this->em->getRepository(Registration::class)->find($id);
        if (null === $registration) {
            return new JsonResponse(['detail' => 'Inscription introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $user = $this->getUser();
        if (null === $user || $registration->getUser() !== $user) {
            return new JsonResponse(['detail' => 'Accès refusé.'], Response::HTTP_FORBIDDEN);
        }

        if (Registration::STATUS_PENDING_PAYMENT !== $registration->getStatus()) {
            return new JsonResponse(['detail' => 'Cette inscription ne peut pas être payée.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $event = $registration->getEvent();
        if (null === $event) {
            return new JsonResponse(['detail' => 'Événement invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $baseUrl = rtrim($this->frontUrl, '/');
        $successUrl = $baseUrl.'/payment/success?registrationId='.$registration->getId().'&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = $baseUrl.'/payment/cancel?registrationId='.$registration->getId();

        try {
            $session = $this->paymentGateway->createCheckoutSession($registration, $successUrl, $cancelUrl);
        } catch (\Throwable $e) {
            $this->logger?->error('Stripe checkout retry failed', [
                'registration_id' => $registration->getId(),
                'exception' => $e,
            ]);

            return new JsonResponse(['detail' => 'Le paiement est temporairement indisponible. Veuillez réessayer.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse(['checkoutUrl' => $session['url']]);
    }
}
