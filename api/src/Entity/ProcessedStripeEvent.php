<?php

namespace App\Entity;

use App\Repository\ProcessedStripeEventRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProcessedStripeEventRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_processed_stripe_event', columns: ['event_id'])]
class ProcessedStripeEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $eventId;

    #[ORM\Column]
    private \DateTimeImmutable $processedAt;

    public function __construct(string $eventId)
    {
        $this->eventId = $eventId;
        $this->processedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getProcessedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }
}
