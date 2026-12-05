<?php

namespace App\Payment;

/**
 * Ticket 2 : page de paiement créée chez le prestataire.
 * - id : identifiant de la session (cs_test_... chez Stripe), pour la retrouver dans le webhook ;
 * - url : page de paiement vers laquelle le front redirige l'utilisateur.
 */
final readonly class CheckoutSession
{
    public function __construct(
        public string $id,
        public string $url,
    ) {
    }
}
