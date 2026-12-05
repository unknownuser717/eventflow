<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sonde de vie utilisée par Docker Compose et la CI.
 * Piste « robustesse » : vérifier aussi la base, RabbitMQ, Stripe... et renvoyer 503 si un service manque.
 */
final class HealthController
{
    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }
}
