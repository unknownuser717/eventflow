<?php

namespace App\Payment;

use App\Entity\Registration;

/**
 * Ticket 2 : passerelle factice utilisée en environnement de test (voir config/services.yaml, when@test).
 * Aucun appel réseau. Les tests passent $available à false pour simuler un Stripe injoignable.
 */
final class FakePaymentGateway implements PaymentGateway
{
    public static bool $available = true;

    public function createCheckout(Registration $registration): CheckoutSession
    {
        $this->ensureAvailable();
        $id = 'cs_test_fake_'.$registration->getId();

        return new CheckoutSession($id, 'https://checkout.stripe.test/c/pay/'.$id);
    }

    public function cancelCheckout(string $sessionId): void
    {
        $this->ensureAvailable();
    }

    private function ensureAvailable(): void
    {
        if (!self::$available) {
            throw new PaymentUnavailableException('Stripe injoignable (simulé).');
        }
    }
}
