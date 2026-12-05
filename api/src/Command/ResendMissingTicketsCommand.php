<?php

namespace App\Command;

use App\Entity\Registration;
use App\Enum\RegistrationStatus;
use App\Ticket\TicketRequester;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ticket 3 : rattrapage après une panne de RabbitMQ (ou tout message perdu).
 * Redépose un message GenerateTicket pour chaque inscription confirmée ou payée dont le billet
 * n'existe pas ou n'a pas été envoyé. Sans risque de doublon : le handler ne crée qu'un billet par
 * inscription et n'envoie pas un billet déjà envoyé. Peut donc être relancée autant de fois que voulu.
 */
#[AsCommand(name: 'app:tickets:resend-missing', description: 'Redemande les billets non envoyés (après une panne de la file de messages)')]
final class ResendMissingTicketsCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TicketRequester $tickets,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        /** @var list<Registration> $registrations */
        $registrations = $this->em->createQueryBuilder()
            ->select('r')
            ->from(Registration::class, 'r')
            ->leftJoin('r.ticket', 't')
            ->where('r.status IN (:statuses)')
            ->andWhere('t.id IS NULL OR t.emailedAt IS NULL')
            ->setParameter('statuses', [RegistrationStatus::Confirmed->value, RegistrationStatus::Paid->value])
            ->getQuery()
            ->getResult();

        $failed = 0;
        foreach ($registrations as $registration) {
            if (!$this->tickets->request($registration)) {
                ++$failed;
            }
        }

        $output->writeln(\sprintf('%d billet(s) redemandé(s), %d échec(s).', \count($registrations) - $failed, $failed));

        if ($failed > 0) {
            $output->writeln('La file de messages est-elle démarrée ? (docker compose start rabbitmq) Relancez ensuite la commande.');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
