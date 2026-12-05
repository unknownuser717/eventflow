<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\Ticket;
use App\Message\GenerateTicket;
use App\MessageHandler\GenerateTicketHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * Ticket 3 : billet PDF + QR code envoyé par mail, en asynchrone.
 * En test, le transport « async » est in-memory:// (messenger.yaml) et le mailer null:// :
 * on vérifie ce qui est DÉPOSÉ dans la file, puis on exécute le handler nous-mêmes, comme le worker.
 */
final class TicketTest extends ApiTestCase
{
    public function testFreeRegistrationDispatchesGenerateTicketWithoutGeneratingAnything(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createEvent();

        $response = $this->createAuthenticatedClient('alice@eventflow.test')->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['status' => 'confirmed', 'ticketAvailable' => false]);

        /** @var InMemoryTransport $async */
        $async = static::getContainer()->get('messenger.transport.async');
        $sent = $async->getSent();
        $this->assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        $this->assertInstanceOf(GenerateTicket::class, $message);
        $this->assertSame($response->toArray()['id'], $message->registrationId);

        // Rien n'a été fait pendant la requête : ni billet, ni mail. C'est le travail du worker.
        $this->assertSame(0, $this->freshEm()->getRepository(Ticket::class)->count([]));
        $this->assertEmailCount(0);
    }

    public function testHandlerCreatesTicketAndEmailsPdfAttachment(): void
    {
        $registration = $this->createConfirmedRegistration('alice@eventflow.test');

        $this->handler()(new GenerateTicket((int) $registration->getId()));

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'To', 'alice@eventflow.test');
        $this->assertEmailAttachmentCount($email, 1);

        $attachment = $email->getAttachments()[0];
        $this->assertSame('application/pdf', $attachment->getMediaType().'/'.$attachment->getMediaSubtype());
        $this->assertStringStartsWith('%PDF', $attachment->getBody());
        $this->assertGreaterThan(1000, \strlen($attachment->getBody()));

        $ticket = $this->freshEm()->getRepository(Ticket::class)->findOneBy(['registration' => $registration->getId()]);
        $this->assertNotNull($ticket);
        $this->assertNotNull($ticket->getEmailedAt());
    }

    public function testHandlingTheSameMessageTwiceSendsOneTicketOnly(): void
    {
        $registration = $this->createConfirmedRegistration('alice@eventflow.test');
        $message = new GenerateTicket((int) $registration->getId());

        $this->handler()($message);
        $this->handler()($message); // nouvelle tentative, webhook reçu deux fois, resend-missing...

        $this->assertEmailCount(1);
        $this->assertSame(1, $this->freshEm()->getRepository(Ticket::class)->count([]));
    }

    public function testOwnerCanDownloadTicketButNotAnotherUser(): void
    {
        $registration = $this->createConfirmedRegistration('alice@eventflow.test');
        $this->createUser('bob@eventflow.test');
        $this->handler()(new GenerateTicket((int) $registration->getId()));
        $url = '/api/registrations/'.$registration->getId().'/ticket';

        $response = $this->createAuthenticatedClient('alice@eventflow.test')->request('GET', $url);
        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename=billet-', (string) $response->getHeaders()['content-disposition'][0]);
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->createAuthenticatedClient('bob@eventflow.test')->request('GET', $url);
        $this->assertResponseStatusCodeSame(403);
    }

    private function createEvent(): Event
    {
        $event = (new Event())
            ->setTitle('Soirée jeux de société')
            ->setLocation('Salle polyvalente')
            ->setCapacity(10)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    /** Inscription gratuite déjà confirmée en base (comme après POST /api/registrations). */
    private function createConfirmedRegistration(string $email): Registration
    {
        $registration = (new Registration())
            ->setUser($this->createUser($email))
            ->setEvent($this->createEvent());
        $this->em->persist($registration);
        $this->em->flush();

        return $registration;
    }

    /** Le handler du conteneur de test, exécuté ici à la place du worker. */
    private function handler(): GenerateTicketHandler
    {
        return static::getContainer()->get(GenerateTicketHandler::class);
    }

    /** Relit la base sans le cache de l'EntityManager (le kernel a pu être redémarré par le client HTTP). */
    private function freshEm(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }
}
