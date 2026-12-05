<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Payment\FakePaymentGateway;
use Stripe\WebhookSignature;

/**
 * Ticket 2 : paiement Stripe (FakePaymentGateway, aucun appel réseau) et webhook.
 * Les webhooks sont signés ici avec le secret de .env.test, exactement comme le ferait Stripe.
 */
final class PaymentTest extends ApiTestCase
{
    private const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function tearDown(): void
    {
        FakePaymentGateway::$available = true;
        parent::tearDown();
    }

    public function testRegisteringToPaidEventCreatesPendingPaymentWithCheckoutUrl(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createPaidEvent(capacity: 3);

        $registration = $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('pending_payment', $registration['status']);
        $this->assertStringStartsWith('https://checkout.stripe.test/', $registration['checkoutUrl']);
        $this->assertNotNull($registration['paymentExpiresAt']);
        // La place en attente de paiement compte dans la jauge.
        $this->assertSame(2, $this->remainingPlaces($event));
    }

    public function testStripeUnavailableReturns503AndFreesThePlace(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createPaidEvent(capacity: 1);
        FakePaymentGateway::$available = false;

        $this->register('alice@eventflow.test', $event);

        $this->assertResponseStatusCodeSame(503);
        $this->assertJsonContains(['detail' => 'Le paiement en ligne est momentanément indisponible. Votre place n\'a pas été réservée : réessayez dans quelques minutes.']);
        $this->assertSame(1, $this->remainingPlaces($event));
        $this->assertSame([], $this->myRegistrations('alice@eventflow.test'));

        // Stripe revenu : l'utilisateur peut réessayer.
        FakePaymentGateway::$available = true;
        $this->register('alice@eventflow.test', $event);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testWebhookWithInvalidSignatureIsRejected(): void
    {
        $payload = $this->stripeEvent('evt_forged', 'checkout.session.completed', 'cs_test_fake_1');

        static::createClient()->request('POST', '/api/webhooks/stripe', [
            'body' => $payload,
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => WebhookSignature::generateSignatureHeader($payload, 'whsec_mauvais_secret'),
            ],
        ]);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testValidCompletedWebhookMarksRegistrationAsPaid(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createPaidEvent();
        $sessionId = $this->sessionIdOf($this->register('alice@eventflow.test', $event));

        $this->sendWebhook('evt_completed_1', 'checkout.session.completed', $sessionId);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['status' => 'processed']);
        $registration = $this->myRegistrations('alice@eventflow.test')[0];
        $this->assertSame('paid', $registration['status']);
        $this->assertNull($registration['checkoutUrl'] ?? null);
    }

    public function testSameWebhookReceivedTwiceIsProcessedOnce(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createPaidEvent();
        $sessionId = $this->sessionIdOf($this->register('alice@eventflow.test', $event));

        $this->sendWebhook('evt_completed_twice', 'checkout.session.completed', $sessionId);
        $this->assertJsonContains(['status' => 'processed']);

        $this->sendWebhook('evt_completed_twice', 'checkout.session.completed', $sessionId);
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['status' => 'already_processed']);
    }

    public function testExpiredSessionWebhookFreesThePlace(): void
    {
        $this->createUser('alice@eventflow.test');
        $event = $this->createPaidEvent(capacity: 1);
        $sessionId = $this->sessionIdOf($this->register('alice@eventflow.test', $event));
        $this->assertSame(0, $this->remainingPlaces($event));

        $this->sendWebhook('evt_expired_1', 'checkout.session.expired', $sessionId);

        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $this->remainingPlaces($event));
        $this->assertSame([], $this->myRegistrations('alice@eventflow.test'));
    }

    private function createPaidEvent(int $capacity = 10, int $priceCents = 1500): Event
    {
        $event = (new Event())
            ->setTitle('Concert test')
            ->setLocation('Salle des fêtes')
            ->setCapacity($capacity)
            ->setPriceCents($priceCents)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    /** @return array<string, mixed> */
    private function register(string $email, Event $event): array
    {
        return $this->createAuthenticatedClient($email)->request('POST', '/api/registrations', [
            'json' => ['event' => '/api/events/'.$event->getId()],
        ])->toArray(false);
    }

    /** @return list<array<string, mixed>> */
    private function myRegistrations(string $email): array
    {
        return $this->createAuthenticatedClient($email)->request('GET', '/api/registrations')->toArray()['member'];
    }

    private bool $readerCreated = false;

    /** Places restantes vues par l'API (un autre utilisateur, pour ne rien changer aux inscriptions testées). */
    private function remainingPlaces(Event $event): int
    {
        if (!$this->readerCreated) {
            $this->createUser('lecteur@eventflow.test');
            $this->readerCreated = true;
        }

        return $this->createAuthenticatedClient('lecteur@eventflow.test')
            ->request('GET', '/api/events/'.$event->getId())->toArray()['remainingPlaces'];
    }

    /** La passerelle factice nomme ses sessions « cs_test_fake_<id de l'inscription> ». */
    private function sessionIdOf(array $registration): string
    {
        return 'cs_test_fake_'.$registration['id'];
    }

    private function stripeEvent(string $eventId, string $type, string $sessionId): string
    {
        return json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => [
                'id' => $sessionId,
                'object' => 'checkout.session',
                'payment_status' => 'checkout.session.completed' === $type ? 'paid' : 'unpaid',
            ]],
        ], \JSON_THROW_ON_ERROR);
    }

    private function sendWebhook(string $eventId, string $type, string $sessionId): void
    {
        $payload = $this->stripeEvent($eventId, $type, $sessionId);

        static::createClient()->request('POST', '/api/webhooks/stripe', [
            'body' => $payload,
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => WebhookSignature::generateSignatureHeader($payload, self::WEBHOOK_SECRET),
            ],
        ]);
    }
}
