<?php

declare(strict_types=1);

namespace App\Fec;

use App\Entity\Business;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Construit la réponse HTTP de téléchargement du FEC : flux en mémoire constante,
 * encodage Windows-1252 (exigence légale), nom de fichier normalisé
 * « SIREN_FEC_YYYYMMDD.txt ».
 */
final class FecResponseFactory
{
    /** Fin de ligne FEC : CRLF (fichier à vocation Windows). */
    private const EOL = "\r\n";

    public function __construct(private readonly FecExporter $exporter)
    {
    }

    public function create(Business $business, int $year): StreamedResponse
    {
        // Lu avant l'ouverture du flux (l'EntityManager est purgé pendant l'export).
        $filename = sprintf('%s_FEC_%d1231.txt', $business->getSiren(), $year);
        $lines = $this->exporter->export($business, $year);

        $response = new StreamedResponse(function () use ($lines): void {
            $out = fopen('php://output', 'wb');
            \assert(false !== $out);

            $sinceFlush = 0;
            foreach ($lines as $line) {
                fwrite($out, $this->toWindows1252($line).self::EOL);

                if (0 === (++$sinceFlush % 200)) {
                    fflush($out);
                }
            }

            fflush($out);
        });

        $response->headers->set('Content-Type', 'text/plain; charset=Windows-1252');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
        ));
        // Évite la mise en tampon par d'éventuels proxys (nginx) : vrai streaming.
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    /**
     * Convertit une ligne UTF-8 en Windows-1252. //TRANSLIT translittère les
     * caractères non représentables plutôt que d'échouer.
     */
    private function toWindows1252(string $utf8): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $utf8);

        return false !== $converted ? $converted : $utf8;
    }
}
