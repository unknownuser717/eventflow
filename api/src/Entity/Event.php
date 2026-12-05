<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\EventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Événement. Ticket 1 : compteur de places prises (registeredCount) et places restantes.
 * Ticket 2 : prix en centimes (priceCents).
 */
#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('ROLE_USER')"),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Patch(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
    order: ['startsAt' => 'ASC'],
)]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $location = '';

    /** Nombre maximum de participants (la « jauge »). */
    #[ORM\Column]
    #[Assert\Positive]
    private int $capacity = 50;

    /**
     * Ticket 1 : nombre de places prises (inscriptions confirmées + en attente de paiement).
     * Compteur stocké plutôt que COUNT(*) : lecture gratuite dans la liste, mais il n'est modifié
     * QUE sous verrou (voir RegistrationProcessor / RegistrationCancelProcessor) pour ne jamais dériver.
     * Pas de setter : non modifiable via l'API.
     */
    #[ORM\Column(options: ['default' => 0])]
    private int $registeredCount = 0;

    /** Ticket 2 : prix en centimes (1500 = 15,00 €). 0 = gratuit, pas de passage par Stripe. */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $priceCents = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function setStartsAt(\DateTimeImmutable $startsAt): static
    {
        $this->startsAt = $startsAt;

        return $this;
    }

    public function getLocation(): string
    {
        return $this->location;
    }

    public function setLocation(string $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): static
    {
        $this->capacity = $capacity;

        return $this;
    }

    public function getPriceCents(): int
    {
        return $this->priceCents;
    }

    public function setPriceCents(int $priceCents): static
    {
        $this->priceCents = $priceCents;

        return $this;
    }

    public function isFree(): bool
    {
        return 0 === $this->priceCents;
    }

    public function getRegisteredCount(): int
    {
        return $this->registeredCount;
    }

    /** Exposé dans GET /api/events et GET /api/events/{id} sous le nom « remainingPlaces ». */
    public function getRemainingPlaces(): int
    {
        return max(0, $this->capacity - $this->registeredCount);
    }

    /** À appeler uniquement avec l'événement verrouillé (PESSIMISTIC_WRITE). */
    public function incrementRegisteredCount(): void
    {
        ++$this->registeredCount;
    }

    /** À appeler uniquement avec l'événement verrouillé (PESSIMISTIC_WRITE). */
    public function decrementRegisteredCount(): void
    {
        $this->registeredCount = max(0, $this->registeredCount - 1);
    }
}
