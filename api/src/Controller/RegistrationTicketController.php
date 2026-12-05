<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Repository\TicketRepository;
use App\Service\TicketPdfGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationTicketController extends AbstractController
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly TicketPdfGenerator $pdfGenerator,
    ) {
    }

    #[Route('/api/registrations/{id}/ticket', name: 'registration_ticket_download', methods: ['GET'])]
    public function __invoke(Registration $registration): Response
    {
        $user = $this->getUser();
        if (null === $user || $registration->getUser() !== $user) {
            return new JsonResponse(['detail' => 'Accès refusé.'], Response::HTTP_FORBIDDEN);
        }

        $ticket = $this->tickets->findOneBy(['registration' => $registration]);
        if (null === $ticket) {
            return new JsonResponse(['detail' => 'Billet indisponible pour cette inscription.'], Response::HTTP_NOT_FOUND);
        }

        $pdf = $this->pdfGenerator->generate($registration, $ticket);

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="billet-%s.pdf"', $ticket->getCode()),
        ]);
    }
}
