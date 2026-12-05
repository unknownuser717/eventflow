<?php

namespace App\Controller;

use App\Entity\Event;
use App\Entity\ProcessedStripeEvent;
use App\Entity\Registration;
use App\Registration\SeatManager;
use App\Ticket\TicketRequester;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Event as StripeEvent;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ticket 2 : POST /api/webhooks/stripe, appelé par Stripe (sans JWT : PUBLIC_ACCESS dans security.yaml).
 *
 * C'est la SEULE source de vérité du paiement. Le retour du navigateur sur success_url ne prouve rien :
 * n'importe qui peut taper l'URL, et un utilisateur qui ferme l'onglet après avoir payé ne revient jamais.
 * Le webhook, lui, est signé avec STRIPE_WEBHOOK_SECRET (HMAC SHA-256 du corps + horodatage) :
 * une requête forgée ou modifiée est rejetée, et l'horodatage limite le rejeu.
 *
 * Idempotence : Stripe peut livrer plusieurs fois le même événement. Son id (evt_...) est mémorisé
 * dans la MÊME transaction que son effet : soit les deux sont enregistrés, soit aucun.
 *
 * Réponse rapide : rien de long ici. Ticket 3 : le billet (PDF + mail) est seulement DEMANDÉ, après le
 * COMMIT, via un message Messenger ; c'est le worker qui le génère. Si le même événement est reçu deux
 * fois, il est ignoré avant même d'arriver ici : pas de 2e message.
 */
#[AsController]
final class StripeWebhookController
{
    /** Ticket 3 : inscription passée à « payée » par cet événement, dont il faut demander le billet après le COMMIT. */
    private ?Registration $paidRegistration = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SeatManager $seats,
        private readonly LoggerInterface $logger,
        private readonly TicketRequester $tickets,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        private readonly string $webhookSecret,
    ) {
    }

    #[Route('/api/webhooks/stripe', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        // Le contrôleur est un service partagé : ne rien garder d'une requête précédente.
        $this->paidRegistration = null;

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->headers->get('Stripe-Signature', ''),
                $this->webhookSecret,
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return new JsonResponse(['error' => 'Signature Stripe invalide.'], 400);
        }

        if (null !== $this->em->find(ProcessedStripeEvent::class, $event->id)) {
            return new JsonResponse(['status' => 'already_processed']);
        }

        try {
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($event): void {
                $em->persist(new ProcessedStripeEvent($event->id, $event->type));

                match ($event->type) {
                    'checkout.session.completed' => $this->onCompleted($event),
                    'checkout.session.expired' => $this->onExpired($event),
                    default => null, // événement non utilisé : mémorisé, sans effet
                };
            });
        } catch (UniqueConstraintViolationException) {
            // Deux livraisons simultanées : l'autre a gagné, cet événement est déjà traité.
            return new JsonResponse(['status' => 'already_processed']);
        }

        // APRÈS le COMMIT : le worker trouvera l'inscription « payée » en base.
        if (null !== $this->paidRegistration) {
            $this->tickets->request($this->paidRegistration);
        }

        return new JsonResponse(['status' => 'processed']);
    }

    private function onCompleted(StripeEvent $event): void
    {
        $session = $event->data->object;
        $registration = $this->findRegistration($session->id);
        if (null === $registration) {
            // Ex. « stripe trigger » ou inscription annulée pendant le paiement : à rembourser à la main.
            $this->logger->warning('Paiement reçu pour une inscription inconnue', ['session' => $session->id]);

            return;
        }

        if ('paid' !== ($session->payment_status ?? 'paid')) {
            return; // paiement différé non encore encaissé : rien à valider
        }

        // Même verrou que la purge : on ne valide pas une inscription en train d'être supprimée.
        $eventEntity = $registration->getEvent();
        \assert($eventEntity instanceof Event);
        $this->em->refresh($eventEntity, LockMode::PESSIMISTIC_WRITE);

        if ($registration->isPendingPayment()) {
            $registration->markPaid();
            $this->paidRegistration = $registration;
        }
    }

    private function onExpired(StripeEvent $event): void
    {
        $registration = $this->findRegistration($event->data->object->id);

        // Session abandonnée : la place réservée est rendue (déjà payée ou déjà annulée : rien à faire).
        if (null !== $registration && $registration->isPendingPayment()) {
            $this->seats->releaseLocked($registration);
        }
    }

    private function findRegistration(string $sessionId): ?Registration
    {
        return $this->em->getRepository(Registration::class)->findOneBy(['stripeSessionId' => $sessionId]);
    }
}
