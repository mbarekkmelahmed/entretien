<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Request\CreateInvoiceRequest;
use App\Dto\Request\InvoiceListQuery;
use App\Dto\Response\InvoiceView;
use App\Entity\Business;
use App\Security\Voter\BusinessVoter;
use App\Service\InvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Factures rattachées à une entreprise (dossier client).
 *
 * Le contrôleur reste fin : résolution de l'entité, contrôle d'accès via le
 * {@see BusinessVoter}, délégation au {@see InvoiceService}, sérialisation.
 */
#[Route('/api/businesses/{id}/invoices', requirements: ['id' => '\d+'])]
final class BusinessInvoiceController extends AbstractController
{
    public function __construct(private readonly InvoiceService $invoiceService)
    {
    }

    #[Route('', name: 'api_business_invoices_list', methods: ['GET'])]
    public function list(
        Business $business,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]
        InvoiceListQuery $query = new InvoiceListQuery(),
    ): JsonResponse {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $business);

        return $this->json($this->invoiceService->listInvoices($business, $query));
    }

    #[Route('', name: 'api_business_invoices_create', methods: ['POST'])]
    public function create(
        Business $business,
        #[MapRequestPayload]
        CreateInvoiceRequest $payload,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $business);

        $invoice = $this->invoiceService->createInvoice($business, $payload);

        return $this->json(InvoiceView::fromEntity($invoice), Response::HTTP_CREATED);
    }
}
