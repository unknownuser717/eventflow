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
// Ticket 2 : retrouver l'inscription à partir de la session Checkout reçue dans le webhook
#[ORM\UniqueConstraint(name: 'uniq_registration_stripe_session', columns: ['stripe_session_id'])]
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

    /** Ticket 2 : identifiant de la session Stripe Checkout (cs_test_...). Interne, non exposé. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeSessionId = null;

    /** Ticket 2 : page de paiement Stripe, pour (re)lancer le paiement depuis le front. */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['registration:read'])]
    private ?string $checkoutUrl = null;

    /** Ticket 2 : au-delà, la session Checkout a expiré et la place réservée est libérée. */
    #[ORM\Column(nullable: true)]
    #[Groups(['registration:read'])]
    private ?\DateTimeImmutable $paymentExpiresAt = null;

    /** Ticket 3 : billet, créé par le worker (GenerateTicketHandler) une fois l'inscription confirmée. */
    #[ORM\OneToOne(mappedBy: 'registration')]
    private ?Ticket $ticket = null;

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

    public function getStripeSessionId(): ?string
    {
        return $this->stripeSessionId;
    }

    public function getCheckoutUrl(): ?string
    {
        return $this->checkoutUrl;
    }

    public function getPaymentExpiresAt(): ?\DateTimeImmutable
    {
        return $this->paymentExpiresAt;
    }

    /** Ticket 2 : place réservée en attendant le paiement. */
    public function awaitPayment(\DateTimeImmutable $expiresAt): static
    {
        $this->status = RegistrationStatus::PendingPayment;
        $this->paymentExpiresAt = $expiresAt;

        return $this;
    }

    public function attachCheckout(string $sessionId, string $url): static
    {
        $this->stripeSessionId = $sessionId;
        $this->checkoutUrl = $url;

        return $this;
    }

    /** Ticket 2 : appelé UNIQUEMENT par le webhook checkout.session.completed. */
    public function markPaid(): static
    {
        $this->status = RegistrationStatus::Paid;
        $this->checkoutUrl = null;
        $this->paymentExpiresAt = null;

        return $this;
    }

    public function isPendingPayment(): bool
    {
        return RegistrationStatus::PendingPayment === $this->status;
    }

    /** Ticket 3 : inscription qui donne droit à un billet (gratuite confirmée, ou payée). */
    public function isConfirmed(): bool
    {
        return RegistrationStatus::Confirmed === $this->status || RegistrationStatus::Paid === $this->status;
    }

    public function getTicket(): ?Ticket
    {
        return $this->ticket;
    }

    /** Ticket 3 : exposé sous le nom « ticketAvailable » : le front affiche alors le bouton de téléchargement. */
    #[Groups(['registration:read'])]
    public function isTicketAvailable(): bool
    {
        return null !== $this->ticket;
    }
}
