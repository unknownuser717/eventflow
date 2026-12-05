<?php

namespace App\Enum;

/**
 * État d'une inscription.
 * Les deux états comptent dans la jauge : une place « en attente de paiement » est réservée.
 */
enum RegistrationStatus: string
{
    /** Inscription validée à un événement gratuit. */
    case Confirmed = 'confirmed';

    /** Ticket 2 : place réservée, en attente du webhook Stripe « checkout.session.completed ». */
    case PendingPayment = 'pending_payment';

    /** Ticket 2 : paiement confirmé PAR LE WEBHOOK Stripe (jamais par le retour du navigateur). */
    case Paid = 'paid';
}
