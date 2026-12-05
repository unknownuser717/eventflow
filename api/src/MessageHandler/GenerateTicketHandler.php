<?php

namespace App\MessageHandler;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\Ticket;
use App\Entity\User;
use App\Message\GenerateTicket;
use App\Ticket\TicketPdfGenerator;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

/**
 * Ticket 3 : exécuté par le WORKER (jamais pendant la requête HTTP) : crée le billet, génère le PDF,
 * l'envoie par mail en pièce jointe.
 *
 * Envoi SMTP direct (TransportInterface) et non MailerInterface : MailerInterface redéposerait un 2e
 * message (SendEmailMessage) dans la file. Ici, si Mailpit est en panne, c'est CE message qui échoue :
 * Messenger le retente (retry_strategy de messenger.yaml), puis le range dans « failed » ;
 * « messenger:failed:retry » le rejoue une fois le serveur mail revenu.
 *
 * Rejouable sans doublon (nouvelle tentative, webhook reçu deux fois, resend-missing) :
 * - un seul billet par inscription (contrainte unique en base) : on réutilise celui qui existe ;
 * - emailedAt renseigné APRÈS un envoi réussi : un billet déjà envoyé ne l'est pas une 2e fois.
 */
#[AsMessageHandler]
final class GenerateTicketHandler
{
    public const FROM = 'noreply@eventflow.test';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TicketPdfGenerator $pdfGenerator,
        private readonly TransportInterface $mailerTransport,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateTicket $message): void
    {
        $registration = $this->em->find(Registration::class, $message->registrationId);
        if (null === $registration || !$registration->isConfirmed()) {
            // Annulée entre-temps, ou paiement pas encore reçu : rien à faire, et rien à retenter.
            $this->logger->info('Billet non généré : inscription absente ou non confirmée', ['registration' => $message->registrationId]);

            return;
        }

        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['registration' => $registration])
            ?? $this->createTicket($registration);

        if ($ticket->isEmailed()) {
            $this->logger->info('Billet déjà envoyé, message ignoré', ['ticket' => $ticket->getId()->toRfc4122()]);

            return;
        }

        $user = $registration->getUser();
        \assert($user instanceof User);
        $event = $registration->getEvent();
        \assert($event instanceof Event);

        $email = (new Email())
            ->from(self::FROM)
            ->to($user->getEmail())
            ->subject('Votre billet : '.$event->getTitle())
            ->text(\sprintf(
                "Bonjour,\n\nVotre inscription à « %s » (%s, %s) est confirmée.\nVotre billet est en pièce jointe : présentez son QR code à l'entrée.\n\nÀ bientôt,\nEventFlow",
                $event->getTitle(),
                $event->getStartsAt()?->format('d/m/Y à H:i') ?? '',
                $event->getLocation(),
            ))
            ->attach($this->pdfGenerator->generate($ticket), $this->pdfGenerator->filename($ticket), 'application/pdf');

        // Exception (SMTP injoignable...) : le message échoue et sera retenté ; emailedAt reste vide.
        $this->mailerTransport->send($email);

        $ticket->markEmailed();
        $this->em->flush();
    }

    private function createTicket(Registration $registration): Ticket
    {
        $ticket = new Ticket($registration);
        $this->em->persist($ticket);

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Un autre worker vient de créer le billet de cette inscription. L'EntityManager est fermé
            // après cette erreur : on fait échouer le message, la nouvelle tentative réutilisera ce billet.
            throw new \RuntimeException('Billet créé en parallèle pour l\'inscription '.$registration->getId().' : nouvelle tentative.', 0, $e);
        }

        return $ticket;
    }
}
