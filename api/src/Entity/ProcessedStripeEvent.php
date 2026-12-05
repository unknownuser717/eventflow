<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Ticket 2 : idempotence du webhook.
 * Chaque événement Stripe traité est mémorisé par son identifiant (evt_...), qui est la clé primaire :
 * si Stripe renvoie le même événement (nouvelle tentative, « stripe events resend »), il est ignoré.
 * Non exposé par l'API.
 */
#[ORM\Entity]
class ProcessedStripeEvent
{
    #[ORM\Column]
    private \DateTimeImmutable $processedAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $id,

        #[ORM\Column(length: 100)]
        private string $type,
    ) {
        $this->processedAt = new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getProcessedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }
}
