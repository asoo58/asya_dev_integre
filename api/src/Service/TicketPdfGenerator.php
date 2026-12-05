<?php

namespace App\Service;

use App\Entity\Registration;
use App\Entity\Ticket;
use Dompdf\Dompdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;

final class TicketPdfGenerator
{
    public function generate(Registration $registration, Ticket $ticket): string
    {
        $event = $registration->getEvent();
        $user = $registration->getUser();
        if (null === $event || null === $user) {
            throw new \RuntimeException('Registration is missing event or user.');
        }

        $qrResult = new Builder(
            writer: new SvgWriter(),
            data: $ticket->getCode(),
            size: 220,
            margin: 10,
        )->build();
        $qrDataUri = $qrResult->getDataUri();

        $html = $this->renderHtml(
            $event->getTitle(),
            $event->getStartsAt(),
            $event->getLocation(),
            (string) $user->getEmail(),
            $ticket->getCode(),
            $qrDataUri,
        );

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function renderHtml(string $title, ?\DateTimeImmutable $startsAt, string $location, string $email, string $code, string $qrDataUri): string
    {
        $date = $startsAt?->format('d/m/Y H:i') ?? '';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeLocation = htmlspecialchars($location, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeDate = htmlspecialchars($date, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeQr = htmlspecialchars($qrDataUri, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: DejaVu Sans, sans-serif; color: #222; }
    .ticket { border: 2px solid #333; padding: 24px; }
    h1 { margin-top: 0; }
    .meta { margin: 8px 0; }
    .qr { margin-top: 24px; text-align: center; }
    .code { font-size: 12px; color: #555; word-break: break-all; }
  </style>
</head>
<body>
  <div class="ticket">
    <h1>Billet EventFlow</h1>
    <p class="meta"><strong>Événement :</strong> {$safeTitle}</p>
    <p class="meta"><strong>Date :</strong> {$safeDate}</p>
    <p class="meta"><strong>Lieu :</strong> {$safeLocation}</p>
    <p class="meta"><strong>Participant :</strong> {$safeEmail}</p>
    <div class="qr">
      <img src="{$safeQr}" alt="QR code" width="220" height="220">
      <p class="code">Code billet : {$safeCode}</p>
    </div>
  </div>
</body>
</html>
HTML;
    }
}
