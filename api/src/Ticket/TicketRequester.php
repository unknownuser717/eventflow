<?php

namespace App\Ticket;

use App\Entity\Registration;
use App\Message\GenerateTicket;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Ticket 3 : demande la génération du billet, à appeler APRÈS le COMMIT de l'inscription ou du paiement
 * (jamais pendant la transaction : le worker pourrait lire la base avant le COMMIT, ou un message
 * serait déposé pour une inscription finalement annulée par un ROLLBACK).
 *
 * Choix « RabbitMQ en panne » : l'inscription (ou le paiement) est déjà enregistrée, on ne l'annule PAS
 * pour un billet qui peut être envoyé plus tard. L'erreur est journalisée, la requête HTTP réussit,
 * et « app:tickets:resend-missing » redépose les messages manquants une fois RabbitMQ revenu.
 */
final class TicketRequester
{
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return bool false si le message n'a pas pu être déposé (file injoignable) */
    public function request(Registration $registration): bool
    {
        $registrationId = $registration->getId();
        \assert(null !== $registrationId);

        try {
            $this->bus->dispatch(new GenerateTicket($registrationId));
        } catch (TransportException $e) {
            $this->logger->error('File de messages injoignable : billet non demandé, à relancer avec app:tickets:resend-missing', [
                'registration' => $registrationId,
                'exception' => $e,
            ]);

            return false;
        }

        return true;
    }
}
