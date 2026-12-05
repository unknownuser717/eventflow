<?php

namespace App\Payment;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ticket 2 : implémentation Stripe Checkout (mode test) de PaymentGateway.
 *
 * Trajet d'un paiement :
 *   front --POST /api/registrations--> API --checkout.sessions.create--> Stripe   (ici)
 *   front <--checkoutUrl-- API ; le navigateur part sur la page Stripe et paie
 *   Stripe --POST /api/webhooks/stripe (signé)--> API : l'inscription passe à « payée »
 *   Stripe redirige le navigateur vers success_url : simple message, rien n'est validé là.
 */
final class StripePaymentGateway implements PaymentGateway
{
    /** L'utilisateur attend la réponse : mieux vaut un 503 rapide qu'une page qui tourne. */
    private const CONNECT_TIMEOUT_SECONDS = 3;
    private const TIMEOUT_SECONDS = 10;

    private ?StripeClient $client = null;

    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private readonly string $secretKey,
        #[Autowire(env: 'FRONT_URL')]
        private readonly string $frontUrl,
    ) {
    }

    public function createCheckout(Registration $registration): CheckoutSession
    {
        $event = $registration->getEvent();
        \assert($event instanceof Event);
        $user = $registration->getUser();
        \assert($user instanceof User);
        $expiresAt = $registration->getPaymentExpiresAt();
        \assert(null !== $expiresAt);

        $eventsPage = rtrim($this->frontUrl, '/').'/events';

        try {
            $session = $this->client()->checkout->sessions->create([
                'mode' => 'payment',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => $event->getPriceCents(),
                        'product_data' => ['name' => $event->getTitle()],
                    ],
                ]],
                'customer_email' => $user->getEmail(),
                'client_reference_id' => (string) $registration->getId(),
                'metadata' => ['registration_id' => (string) $registration->getId()],
                // Même échéance que la place réservée : après, Stripe envoie checkout.session.expired.
                'expires_at' => $expiresAt->getTimestamp(),
                // Retour du navigateur : affichage d'un message uniquement (voir le webhook).
                'success_url' => $eventsPage.'?payment=success',
                'cancel_url' => $eventsPage.'?payment=cancel',
            ]);
        } catch (ApiErrorException $e) {
            throw new PaymentUnavailableException('Création de la session Stripe impossible : '.$e->getMessage(), 0, $e);
        }

        if (null === $session->url) {
            throw new PaymentUnavailableException('Stripe n\'a pas renvoyé d\'URL de paiement.');
        }

        return new CheckoutSession($session->id, $session->url);
    }

    public function cancelCheckout(string $sessionId): void
    {
        try {
            $this->client()->checkout->sessions->expire($sessionId);
        } catch (ApiErrorException $e) {
            throw new PaymentUnavailableException('Fermeture de la session Stripe impossible : '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Client construit à la demande : une clé absente ne casse que le paiement (503),
     * pas l'injection du service, ni donc les inscriptions aux événements gratuits.
     */
    private function client(): StripeClient
    {
        if ('' === trim($this->secretKey)) {
            throw new PaymentUnavailableException('STRIPE_SECRET_KEY n\'est pas configurée (api/.env.local).');
        }

        if (null === $this->client) {
            $http = new CurlClient();
            $http->setConnectTimeout(self::CONNECT_TIMEOUT_SECONDS);
            $http->setTimeout(self::TIMEOUT_SECONDS);
            ApiRequestor::setHttpClient($http);

            $this->client = new StripeClient(['api_key' => $this->secretKey, 'max_network_retries' => 0]);
        }

        return $this->client;
    }
}
