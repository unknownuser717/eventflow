<?php

namespace App\Payment;

/**
 * Ticket 2 : le prestataire de paiement ne répond pas ou refuse la requête
 * (réseau coupé, délai dépassé, clé absente ou invalide...).
 * Transformée en 503 avec un message lisible par RegistrationProcessor : jamais de 500.
 */
final class PaymentUnavailableException extends \RuntimeException
{
}
