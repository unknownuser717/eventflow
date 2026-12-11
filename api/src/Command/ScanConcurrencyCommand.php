<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Ticket 4A : démonstration de la validation unique d'un billet.
 * Envoie N scans EN MÊME TEMPS du même billet (par deux contrôleurs : scanner et admin)
 * et vérifie qu'exactement UN est « valid », tous les autres « already_used ».
 *
 *   make scan-concurrency n=10   (ou : docker compose exec api php bin/console app:scan:concurrency)
 *
 * Le billet de démo (inscription de scan-race@eventflow.test) est créé une seule fois, puis remis
 * « non utilisé » à chaque lancement : la démo est rejouable.
 * Uniquement en dev (symfony/http-client n'est installé qu'en dev).
 */
#[When(env: 'dev')]
#[AsCommand(name: 'app:scan:concurrency', description: 'Scanne N fois en parallèle le même billet et vérifie qu\'il n\'est validé qu\'une fois')]
final class ScanConcurrencyCommand
{
    private const PARTICIPANT = 'scan-race@eventflow.test';
    private const SCANNERS = ['scanner@eventflow.test', 'admin@eventflow.test'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Nombre de scans simultanés')] int $requests = 10,
        #[Option(description: 'Titre de l\'événement du billet de démo')] string $event = 'Soirée jeux de société',
        #[Option(description: 'URL de l\'API vue depuis le conteneur')] string $url = 'http://localhost:8000',
    ): int {
        $target = $this->em->getRepository(Event::class)->findOneBy(['title' => $event]);
        if (null === $target) {
            $io->error("Événement « $event » introuvable. Lancez « make seed ».");

            return Command::FAILURE;
        }

        // 1. Billet de démo, créé une fois puis remis à « non utilisé »
        $ticket = $this->demoTicket($target);
        $ticketId = $ticket->getId();
        $this->em->createQuery('UPDATE '.Ticket::class.' t SET t.usedAt = NULL, t.usedBy = NULL WHERE t.id = :id')
            ->setParameter('id', $ticketId, UuidType::NAME)
            ->execute();

        // 2. Un token par contrôleur (comptes de démo créés par app:seed)
        $client = HttpClient::create(['base_uri' => $url]);
        $tokens = [];
        foreach (self::SCANNERS as $email) {
            $tokens[] = $client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => 'password']])->toArray()['token'];
        }

        // 3. Tous les scans partent EN PARALLÈLE (multiplexage curl), en alternant les deux contrôleurs
        $io->text(\sprintf('Envoi de %d scans simultanés du billet %s (« %s »)…', $requests, $ticketId->toRfc4122(), $event));
        $responses = [];
        for ($i = 0; $i < $requests; ++$i) {
            $responses[] = $client->request('POST', '/api/tickets/'.$ticketId->toRfc4122().'/scan', [
                'auth_bearer' => $tokens[$i % \count($tokens)],
            ]);
        }

        $statuses = [];
        foreach ($responses as $response) {
            $key = $response->getStatusCode().' '.($response->toArray(false)['status'] ?? '?');
            $statuses[$key] = ($statuses[$key] ?? 0) + 1;
        }
        ksort($statuses);

        // 4. Vérification : exactement un « valid », et le billet est bien marqué utilisé en base
        $this->em->clear();
        $saved = $this->em->find(Ticket::class, $ticketId);
        $valid = $statuses['200 valid'] ?? 0;

        $io->table(['Réponse', 'Nombre'], array_map(fn ($s, $n) => [$s, $n], array_keys($statuses), $statuses));
        $io->text(\sprintf('En base : utilisé à %s par %s', $saved?->getUsedAt()?->format('H:i:s') ?? '—', $saved?->getUsedBy() ?? '—'));

        if (1 !== $valid || null === $saved?->getUsedAt() || $valid + ($statuses['409 already_used'] ?? 0) !== $requests) {
            $io->error("Attendu : 1 « valid » et {$requests} réponses en tout. Obtenu : $valid « valid ».");

            return Command::FAILURE;
        }
        $io->success('Le billet n\'a été validé qu\'une seule fois.');

        return Command::SUCCESS;
    }

    /** Inscription confirmée de scan-race@eventflow.test à l'événement, avec son billet. */
    private function demoTicket(Event $event): Ticket
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => self::PARTICIPANT]);
        if (null === $user) {
            $user = new User(self::PARTICIPANT);
            $user->setPassword($this->hasher->hashPassword($user, 'password'));
            $this->em->persist($user);
            $this->em->flush();
        }

        $registration = $this->em->getRepository(Registration::class)->findOneBy(['user' => $user, 'event' => $event]);
        if (null === $registration) {
            // Comme RegistrationProcessor : la jauge n'est modifiée que sous le verrou de l'événement.
            $registration = (new Registration())->setUser($user)->setEvent($event);
            $this->em->wrapInTransaction(function (EntityManagerInterface $em) use ($event, $registration): void {
                $em->refresh($event, LockMode::PESSIMISTIC_WRITE);
                $event->incrementRegisteredCount();
                $em->persist($registration);
            });
        }

        $ticket = $registration->getTicket() ?? $this->em->getRepository(Ticket::class)->findOneBy(['registration' => $registration]);
        if (null === $ticket) {
            $ticket = new Ticket($registration);
            $this->em->persist($ticket);
            $this->em->flush();
        }

        return $ticket;
    }
}
