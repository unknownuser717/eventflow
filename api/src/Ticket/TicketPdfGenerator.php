<?php

namespace App\Ticket;

use App\Entity\Ticket;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Twig\Environment;

/**
 * Ticket 3 : PDF du billet, régénéré à chaque demande (rien n'est stocké).
 *
 * - QR code en SVG (l'image Docker n'a pas l'extension GD, nécessaire au PNG), intégré en data URI ;
 *   il contient l'UUID du billet, à scanner à l'entrée.
 * - dompdf : aucune ressource distante (setIsRemoteEnabled(false)), police DejaVu Sans pour les accents.
 */
final class TicketPdfGenerator
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /** @return string contenu binaire du PDF (commence par « %PDF ») */
    public function generate(Ticket $ticket): string
    {
        $qrCode = (new Builder(
            writer: new SvgWriter(),
            data: $ticket->getId()->toRfc4122(),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 220,
            margin: 8,
        ))->build();

        $html = $this->twig->render('ticket/ticket.html.twig', [
            'ticket' => $ticket,
            'registration' => $ticket->getRegistration(),
            'event' => $ticket->getRegistration()->getEvent(),
            'qrCode' => $qrCode->getDataUri(),
        ]);

        $options = (new Options())
            ->setIsRemoteEnabled(false)
            ->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function filename(Ticket $ticket): string
    {
        return 'billet-'.$ticket->getId()->toRfc4122().'.pdf';
    }
}
