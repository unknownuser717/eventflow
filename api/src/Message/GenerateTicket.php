<?php

namespace App\Message;

/**
 * Ticket 3 : « génère et envoie le billet de cette inscription ».
 *
 * Déposé dans la file « async » (RabbitMQ) après le COMMIT de l'inscription gratuite ou du paiement,
 * traité par le worker (App\MessageHandler\GenerateTicketHandler).
 * Ne contient que l'ID, pas l'entité : le message est sérialisé dans RabbitMQ et peut être traité
 * bien plus tard (worker arrêté, nouvelles tentatives) ; le handler relit l'état À JOUR en base.
 */
final readonly class GenerateTicket
{
    public function __construct(public int $registrationId)
    {
    }
}
