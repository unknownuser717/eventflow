<?php

namespace App\Payment;

use App\Entity\Registration;

/**
 * Ticket 2 : notre interface de paiement. Le reste du code ne connaît pas Stripe :
 * - en dev/prod : StripePaymentGateway (vraie API Stripe, mode test) ;
 * - en test : FakePaymentGateway (aucun appel réseau, voir config/services.yaml).
 * Changer de prestataire = écrire une autre implémentation.
 */
interface PaymentGateway
{
    /**
     * Crée la page de paiement pour une inscription en attente de paiement.
     *
     * @throws PaymentUnavailableException prestataire injoignable, clé invalide...
     */
    public function createCheckout(Registration $registration): CheckoutSession;

    /**
     * Ferme une page de paiement (inscription annulée) pour qu'elle ne puisse plus être payée.
     *
     * @throws PaymentUnavailableException
     */
    public function cancelCheckout(string $sessionId): void;
}
