<?php

namespace App\Tests\Api;

use App\Entity\Event;

/**
 * Ticket 1 : inscription à un événement et gestion de la jauge.
 */
final class RegistrationTest extends ApiTestCase
{
    private function createEvent(int $capacity = 10, string $startsAt = '+1 week', string $title = 'Atelier test'): Event
    {
        $event = (new Event())
            ->setTitle($title)
            ->setLocation('Salle 101')
            ->setCapacity($capacity)
            ->setStartsAt(new \DateTimeImmutable($startsAt));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    private function register(string $email, Event $event): void
    {
        $this->createAuthenticatedClient($email)->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
        ]);
    }

    public function testUserCanRegisterAndRemainingPlacesDecrease(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(capacity: 3);

        $this->register('alice@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['event' => '/api/events/'.$event->getId(), 'status' => 'confirmed']);

        $this->createAuthenticatedClient('alice@eventflow.test')->request('GET', '/api/events/'.$event->getId());
        $this->assertJsonContains(['capacity' => 3, 'remainingPlaces' => 2]);
    }

    public function testRegistrationIsRefusedWhenEventIsFull(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent(capacity: 1);

        $this->register('alice@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(201);

        $this->register('bob@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(409);
        $this->assertJsonContains(['detail' => 'Complet : il ne reste plus aucune place pour cet événement.']);
    }

    public function testUserCannotRegisterTwice(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();

        $this->register('alice@eventflow.test', $event);
        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(409);
        $this->assertJsonContains(['detail' => 'Vous êtes déjà inscrit à cet événement.']);
    }

    public function testPastEventRefusesRegistration(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent(startsAt: '-1 day');

        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testUserOnlySeesOwnRegistrations(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent();
        $this->register('alice@eventflow.test', $event);
        $aliceRegistrationIri = $this->createAuthenticatedClient('alice@eventflow.test')
            ->request('GET', '/api/registrations')->toArray()['member'][0]['@id'];

        $bob = $this->createAuthenticatedClient('bob@eventflow.test');

        // La liste de Bob est vide...
        $bob->request('GET', '/api/registrations');
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['totalItems' => 0]);

        // ... et il ne peut ni lire ni annuler l'inscription d'Alice.
        $bob->request('GET', $aliceRegistrationIri);
        $this->assertResponseStatusCodeSame(403);
        $bob->request('DELETE', $aliceRegistrationIri);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testCancellingFreesThePlace(): void
    {
        $this->createUser('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $event = $this->createEvent(capacity: 1);
        $this->register('alice@eventflow.test', $event);

        $alice = $this->createAuthenticatedClient('alice@eventflow.test');
        $iri = $alice->request('GET', '/api/registrations')->toArray()['member'][0]['@id'];
        $alice->request('DELETE', $iri);
        $this->assertResponseStatusCodeSame(204);

        // La place libérée peut être prise par quelqu'un d'autre.
        $this->register('bob@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(201);
    }
}
