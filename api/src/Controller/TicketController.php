<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Entity\User;
use App\Ticket\TicketPdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Ticket 3 : GET /api/registrations/{id}/ticket, retéléchargement du billet PDF.
 * Protégé par le firewall JWT « api » (security.yaml) : le front passe par HttpClient pour envoyer le token.
 * Le PDF n'est pas stocké : il est régénéré à chaque téléchargement, à partir du billet en base.
 */
#[AsController]
final class TicketController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly TicketPdfGenerator $pdfGenerator,
    ) {
    }

    #[Route('/api/registrations/{id}/ticket', name: 'registration_ticket', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(int $id): Response
    {
        $registration = $this->em->find(Registration::class, $id);
        if (null === $registration) {
            throw new NotFoundHttpException('Inscription introuvable.');
        }

        $user = $this->security->getUser();
        \assert($user instanceof User);
        if ($registration->getUser()?->getUserIdentifier() !== $user->getUserIdentifier()) {
            // Le billet d'un autre participant : 403, comme demandé par le ticket (même règle que GET /api/registrations/{id}).
            throw new AccessDeniedHttpException('Ce billet ne vous appartient pas.');
        }

        $ticket = $registration->getTicket();
        if (null === $ticket) {
            // Le worker ne l'a pas encore créé (ou l'inscription attend son paiement).
            throw new NotFoundHttpException('Billet en cours de génération.');
        }

        return new Response($this->pdfGenerator->generate($ticket), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $this->pdfGenerator->filename($ticket),
            ),
        ]);
    }
}
