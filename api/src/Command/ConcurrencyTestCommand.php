<?php

namespace App\Command;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Ticket 1 : démonstration de la concurrence.
 * Envoie N inscriptions EN MÊME TEMPS (N utilisateurs différents) sur un événement
 * et vérifie que le nombre d'inscrits ne dépasse jamais la jauge.
 *
 *   make concurrency            (ou : docker compose exec api php bin/console app:concurrency-test)
 *
 * Résultat attendu sur « Atelier réparation vélo » (jauge 3) : exactement 3 × 201, le reste en 409.
 * Uniquement en dev (symfony/http-client n'est installé qu'en dev).
 */
#[When(env: 'dev')]
#[AsCommand(name: 'app:concurrency-test', description: 'Lance N inscriptions simultanées sur un événement et vérifie la jauge')]
final class ConcurrencyTestCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Titre de l\'événement visé')] string $event = 'Atelier réparation vélo',
        #[Option(description: 'Nombre de requêtes simultanées')] int $requests = 20,
        #[Option(description: 'URL de l\'API vue depuis le conteneur')] string $url = 'http://localhost:8000',
    ): int {
        $target = $this->em->getRepository(Event::class)->findOneBy(['title' => $event]);
        if (null === $target) {
            $io->error("Événement « $event » introuvable. Lancez « make seed ».");

            return Command::FAILURE;
        }
        $eventId = $target->getId();

        // 1. Remise à zéro de l'événement pour que la démo soit rejouable
        $this->em->createQuery('DELETE FROM '.Registration::class.' r WHERE r.event = :e')->setParameter('e', $target)->execute();
        $this->em->createQuery('UPDATE '.Event::class.' e SET e.registeredCount = 0 WHERE e.id = :id')->setParameter('id', $eventId)->execute();

        // 2. N utilisateurs de test (race1@..., race2@...), créés une seule fois
        $emails = [];
        for ($i = 1; $i <= $requests; ++$i) {
            $email = "race$i@eventflow.test";
            $emails[] = $email;
            if (null === $this->em->getRepository(User::class)->findOneBy(['email' => $email])) {
                $user = new User($email);
                $user->setPassword($this->hasher->hashPassword($user, 'password'));
                $this->em->persist($user);
            }
        }
        $this->em->flush();

        // 3. Un token JWT par utilisateur
        $client = HttpClient::create(['base_uri' => $url]);
        $tokens = [];
        foreach ($emails as $email) {
            $tokens[] = $client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => 'password']])->toArray()['token'];
        }

        // 4. Toutes les inscriptions partent EN PARALLÈLE : HttpClient n'attend pas la réponse
        //    avant d'envoyer la requête suivante (multiplexage curl).
        $io->text(\sprintf('Envoi de %d inscriptions simultanées sur « %s » (jauge %d)…', $requests, $event, $target->getCapacity()));
        $responses = [];
        foreach ($tokens as $token) {
            $responses[] = $client->request('POST', '/api/registrations', [
                'auth_bearer' => $token,
                'json' => ['event' => "/api/events/$eventId"],
            ]);
        }

        $codes = [];
        foreach ($responses as $response) {
            $code = $response->getStatusCode();
            $codes[$code] = ($codes[$code] ?? 0) + 1;
        }
        ksort($codes);

        // 5. Vérification dans la base
        $this->em->clear();
        $count = $this->em->getRepository(Registration::class)->count(['event' => $eventId]);
        $capacity = $this->em->find(Event::class, $eventId)->getCapacity();

        $io->table(['Code HTTP', 'Nombre'], array_map(fn ($c, $n) => [$c, $n], array_keys($codes), $codes));
        $io->text("Inscrits en base : $count / $capacity");

        if ($count > $capacity) {
            $io->error('Surréservation ! La jauge a été dépassée.');

            return Command::FAILURE;
        }
        $io->success('La jauge est respectée.');

        return Command::SUCCESS;
    }
}
