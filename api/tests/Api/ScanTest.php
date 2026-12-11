<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\Ticket;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Ticket 4A : contrôle des billets à l'entrée, POST /api/tickets/{uuid}/scan.
 * Règle métier principale : un billet n'ouvre la porte qu'UNE fois.
 */
final class ScanTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createUser('scanner@eventflow.test', roles: ['ROLE_SCANNER']);
    }

    public function testFirstScanIsValidAndRecordsWhoScannedIt(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test');

        $response = $this->createAuthenticatedClient('scanner@eventflow.test')->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains([
            'status' => 'valid',
            'event' => 'Concert de l\'orchestre étudiant',
            'participant' => 'alice@eventflow.test',
        ]);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DATE_ATOM, $response->toArray()['scannedAt']));

        $saved = $this->freshEm()->find(Ticket::class, $ticket->getId());
        $this->assertNotNull($saved->getUsedAt());
        $this->assertSame('scanner@eventflow.test', $saved->getUsedBy());
    }

    public function testSecondScanIsRefusedWithTheTimeOfTheFirstOne(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test');
        $client = $this->createAuthenticatedClient('scanner@eventflow.test');

        $first = $client->request('POST', $this->url($ticket))->toArray();
        $second = $client->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(409);
        $body = $second->toArray(false);
        $this->assertSame('already_used', $body['status']);
        // Heure ISO 8601 du PREMIER scan, relue en base
        $this->assertSame($first['scannedAt'], $body['firstScanAt']);
        $this->assertSame('scanner@eventflow.test', $body['firstScanBy']);
    }

    public function testUnknownTicket(): void
    {
        $this->createAuthenticatedClient('scanner@eventflow.test')
            ->request('POST', '/api/tickets/'.Uuid::v4()->toRfc4122().'/scan');

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonEquals(['status' => 'unknown']);
    }

    public function testMalformedUuidIsUnknownAndNeverA500(): void
    {
        $this->createAuthenticatedClient('scanner@eventflow.test')
            ->request('POST', '/api/tickets/pas-un-uuid/scan');

        $this->assertResponseStatusCodeSame(404);
        $this->assertJsonEquals(['status' => 'unknown']);
    }

    public function testTicketOfARegistrationAwaitingPaymentIsNotValid(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test', pendingPayment: true);

        $this->createAuthenticatedClient('scanner@eventflow.test')->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(404);
        $this->assertNull($this->freshEm()->find(Ticket::class, $ticket->getId())->getUsedAt());
    }

    public function testAParticipantCannotScan(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test');
        $this->createUser('user@eventflow.test');

        $this->createAuthenticatedClient('user@eventflow.test')->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->freshEm()->find(Ticket::class, $ticket->getId())->getUsedAt());
    }

    public function testScanRequiresAToken(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test');

        static::createClient()->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(401);
    }

    public function testAdminCanScanThanksToTheRoleHierarchy(): void
    {
        $ticket = $this->createTicket('alice@eventflow.test');
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('POST', $this->url($ticket));

        $this->assertResponseStatusCodeSame(200);
        $this->assertJsonContains(['status' => 'valid']);
    }

    /** Billet d'une inscription payée (ou en attente de paiement), comme après le webhook et le worker. */
    private function createTicket(string $email, bool $pendingPayment = false): Ticket
    {
        $event = (new Event())
            ->setTitle('Concert de l\'orchestre étudiant')
            ->setLocation('Amphi A')
            ->setCapacity(200)
            ->setPriceCents(1500)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $registration = (new Registration())
            ->setUser($this->createUser($email))
            ->setEvent($event)
            ->awaitPayment(new \DateTimeImmutable('+35 minutes'));
        if (!$pendingPayment) {
            $registration->markPaid();
        }
        $ticket = new Ticket($registration);

        $this->em->persist($event);
        $this->em->persist($registration);
        $this->em->persist($ticket);
        $this->em->flush();

        return $ticket;
    }

    private function url(Ticket $ticket): string
    {
        return '/api/tickets/'.$ticket->getId()->toRfc4122().'/scan';
    }

    /** Relit la base sans le cache de l'EntityManager. */
    private function freshEm(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }
}
