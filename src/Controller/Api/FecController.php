<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Request\FecQuery;
use App\Entity\Business;
use App\Fec\FecResponseFactory;
use App\Security\Voter\BusinessVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Export du Fichier des Écritures Comptables (FEC) d'une entreprise.
 *
 * GET /api/businesses/{id}/fec?year=YYYY → téléchargement texte (Windows-1252).
 */
#[Route('/api/businesses/{id}/fec', requirements: ['id' => '\d+'])]
final class FecController extends AbstractController
{
    public function __construct(private readonly FecResponseFactory $fecResponseFactory)
    {
    }

    #[Route('', name: 'api_business_fec', methods: ['GET'])]
    public function export(
        Business $business,
        // Pas de valeur par défaut : « year » est obligatoire, l'absence de
        // paramètre doit déclencher la validation (et non être silencieusement ignorée).
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        FecQuery $query,
    ): StreamedResponse {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $business);

        return $this->fecResponseFactory->create($business, $query->year);
    }
}
