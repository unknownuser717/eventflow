<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Registration;
use App\Payment\PaymentGateway;
use App\Payment\PaymentUnavailableException;
use App\Registration\SeatManager;
use Psr\Log\LoggerInterface;

/**
 * DELETE /api/registrations/{id} : annulation, qui libère la place.
 * Même verrou que l'inscription : le compteur n'est jamais modifié sans lui (voir SeatManager).
 * (La vérification « c'est bien MON inscription » est faite avant, par l'attribut security de l'opération.).
 *
 * Ticket 2 : si le paiement était en attente, la page Stripe est fermée pour qu'elle ne puisse plus être payée.
 */
final class RegistrationCancelProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SeatManager $seats,
        private readonly PaymentGateway $payments,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param Registration $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if ($data->isPendingPayment() && null !== $sessionId = $data->getStripeSessionId()) {
            try {
                $this->payments->cancelCheckout($sessionId);
            } catch (PaymentUnavailableException $e) {
                // Pas bloquant : la session expirera seule. Un paiement tardif sera signalé par le webhook.
                $this->logger->warning('Session Stripe non fermée lors de l\'annulation', ['session' => $sessionId, 'exception' => $e]);
            }
        }

        $this->seats->release($data);

        return null;
    }
}
