<?php

namespace App\Enum;

/**
 * État d'une inscription.
 * Les deux états comptent dans la jauge : une place « en attente de paiement » est réservée.
 */
enum RegistrationStatus: string
{
    /** Inscription validée (événement gratuit, ou paiement reçu au ticket 2). */
    case Confirmed = 'confirmed';

    /** Ticket 2 : en attente du webhook Stripe. */
    case PendingPayment = 'pending_payment';
}
