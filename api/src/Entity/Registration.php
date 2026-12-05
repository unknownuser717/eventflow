<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Enum\RegistrationStatus;
use App\Repository\RegistrationRepository;
use App\State\RegistrationCancelProcessor;
use App\State\RegistrationProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Inscription d'un utilisateur à un événement.
 *
 * - POST   /api/registrations        {"event": "/api/events/3"}  -> s'inscrire
 * - GET    /api/registrations        -> MES inscriptions (filtrées par App\Doctrine\CurrentUserExtension)
 * - GET    /api/registrations/{id}   -> une de mes inscriptions (403 sinon)
 * - DELETE /api/registrations/{id}   -> annuler, ce qui libère la place
 */
#[ORM\Entity(repositoryClass: RegistrationRepository::class)]
// Le doublon est interdit PAR LA BASE, pas seulement par le code PHP.
#[ORM\UniqueConstraint(name: 'uniq_registration_user_event', columns: ['user_id', 'event_id'])]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_USER')",
            paginationEnabled: false,
        ),
        new Get(security: 'object.getUser().getUserIdentifier() == user.getUserIdentifier()'),
        new Post(
            security: "is_granted('ROLE_USER')",
            processor: RegistrationProcessor::class,
        ),
        new Delete(
            security: 'object.getUser().getUserIdentifier() == user.getUserIdentifier()',
            processor: RegistrationCancelProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['registration:read']],
    denormalizationContext: ['groups' => ['registration:write']],
    order: ['createdAt' => 'DESC'],
)]
class Registration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['registration:read'])]
    private ?int $id = null;

    /** Jamais exposé ni modifiable par l'API : c'est l'utilisateur connecté (voir RegistrationProcessor). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Précisez l\'événement, par exemple "/api/events/1".')]
    #[Groups(['registration:read', 'registration:write'])]
    private ?Event $event = null;

    #[ORM\Column(length: 20, enumType: RegistrationStatus::class)]
    #[Groups(['registration:read'])]
    private RegistrationStatus $status = RegistrationStatus::Confirmed;

    #[ORM\Column]
    #[Groups(['registration:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getEvent(): ?Event
    {
        return $this->event;
    }

    public function setEvent(?Event $event): static
    {
        $this->event = $event;

        return $this;
    }

    public function getStatus(): RegistrationStatus
    {
        return $this->status;
    }

    public function setStatus(RegistrationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
