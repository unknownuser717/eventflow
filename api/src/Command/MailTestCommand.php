<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Vérifie toute la chaîne asynchrone : Mailer -> Messenger -> RabbitMQ -> worker -> Mailpit.
 * Le mail n'est PAS envoyé ici : il est déposé dans la file « async », c'est le worker qui l'envoie.
 * Coupez le worker (docker compose stop worker), relancez la commande : le mail attend dans RabbitMQ.
 */
#[AsCommand(name: 'app:mail:test', description: 'Envoie un mail de test via la file asynchrone')]
final class MailTestCommand
{
    public function __construct(private readonly MailerInterface $mailer)
    {
    }

    public function __invoke(OutputInterface $output, #[Argument] string $to = 'test@eventflow.test'): int
    {
        $this->mailer->send((new Email())
            ->from('noreply@eventflow.test')
            ->to($to)
            ->subject('EventFlow : test de la chaîne mail')
            ->text('Si vous lisez ceci dans Mailpit, Messenger + RabbitMQ + worker fonctionnent.'));

        $output->writeln("Mail déposé dans la file pour $to. Regardez Mailpit : http://localhost:8025");

        return Command::SUCCESS;
    }
}
