<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Ticket 3 : billet d'une inscription confirmée (gratuite) ou payée.
 *
 * - Identifiant UUID v4 : aléatoire (122 bits), donc unique et non devinable. C'est lui qui est encodé
 *   dans le QR code présenté à l'entrée.
 * - Un seul billet par inscription : OneToOne, colonne registration_id UNIQUE en base.
 * - Le PDF n'est pas stocké : il est régénéré à la demande à partir de ces données.
 * - emailedAt : renseigné après l'envoi réussi du mail, pour ne jamais l'envoyer deux fois.
 * - Ticket 4A : usedAt / usedBy, renseignés au premier scan valide à l'entrée (App\Controller\TicketScanController).
 *   Ils ne sont écrits QUE par l'UPDATE conditionnel du contrôleur, jamais par un setter : c'est ce qui
 *   garantit qu'un billet n'est validé qu'une fois, même avec deux scanners simultanés.
 *
 * Non exposé par API Platform : téléchargement via App\Controller\TicketController.
 */
#[ORM\Entity]
class Ticket
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\OneToOne(inversedBy: 'ticket')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Registration $registration;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailedAt = null;

    /** Ticket 4A : heure du premier scan valide (null = billet pas encore utilisé). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    /** Ticket 4A : email du contrôleur qui a validé le billet. */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $usedBy = null;

    public function __construct(Registration $registration)
    {
        $this->id = Uuid::v4();
        $this->registration = $registration;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRegistration(): Registration
    {
        return $this->registration;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEmailedAt(): ?\DateTimeImmutable
    {
        return $this->emailedAt;
    }

    public function isEmailed(): bool
    {
        return null !== $this->emailedAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function getUsedBy(): ?string
    {
        return $this->usedBy;
    }

    public function isUsed(): bool
    {
        return null !== $this->usedAt;
    }

    /** À appeler uniquement APRÈS un envoi réussi du mail. */
    public function markEmailed(): static
    {
        $this->emailedAt = new \DateTimeImmutable();

        return $this;
    }
}
