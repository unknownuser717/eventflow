<?php

namespace App\Tests\Api;

use App\Entity\Event;

/**
 * Test d'exemple : à imiter pour vos propres fonctionnalités
 * (ex. ticket 1 : « l'inscription est refusée quand la jauge est atteinte »).
 */
final class EventTest extends ApiTestCase
{
    public function testListingEventsRequiresAuthentication(): void
    {
        static::createClient()->request('GET', '/api/events');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testLoginWithWrongPasswordIsRejected(): void
    {
        $this->createUser('alice@eventflow.test');

        static::createClient()->request('POST', '/api/login', [
            'json' => ['email' => 'alice@eventflow.test', 'password' => 'wrong'],
        ]);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testAuthenticatedUserCanListEvents(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->em->persist((new Event())
            ->setTitle('Soirée test')
            ->setLocation('Salle 101')
            ->setCapacity(10)
            ->setStartsAt(new \DateTimeImmutable('+1 week')));
        $this->em->flush();

        $client = $this->createAuthenticatedClient('alice@eventflow.test');
        $client->request('GET', '/api/events');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            'totalItems' => 1,
            'member' => [['title' => 'Soirée test', 'capacity' => 10]],
        ]);
    }

    public function testSimpleUserCannotCreateEvent(): void
    {
        $this->createUser('alice@eventflow.test');

        $this->createAuthenticatedClient('alice@eventflow.test')->request('POST', '/api/events', [
            'json' => ['title' => 'Pirate', 'location' => 'Nulle part', 'capacity' => 5, 'startsAt' => '2030-01-01T10:00:00+00:00'],
            'headers' => ['Content-Type' => 'application/ld+json'],
        ]);

        $this->assertResponseStatusCodeSame(403);
    }
}
