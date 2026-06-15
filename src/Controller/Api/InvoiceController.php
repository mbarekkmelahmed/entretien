<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Response\AccountingEntryView;
use App\Dto\Response\InvoiceView;
use App\Entity\Invoice;
use App\Repository\AccountingEntryRepository;
use App\Security\Voter\BusinessVoter;
use App\Service\InvoiceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Actions sur une facture : validation, intégration comptable, consultation des
 * écritures. L'isolation par cabinet est appliquée via l'entreprise porteuse.
 */
#[Route('/api/invoices/{id}', requirements: ['id' => '\d+'])]
final class InvoiceController extends AbstractController
{
    public function __construct(private readonly InvoiceService $invoiceService)
    {
    }

    #[Route('/validate', name: 'api_invoice_validate', methods: ['POST'])]
    public function validate(Invoice $invoice): JsonResponse
    {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $invoice->getBusiness());

        $this->invoiceService->validateInvoice($invoice);

        return $this->json(InvoiceView::fromEntity($invoice));
    }

    #[Route('/post', name: 'api_invoice_post', methods: ['POST'])]
    public function post(Invoice $invoice): JsonResponse
    {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $invoice->getBusiness());

        $entries = $this->invoiceService->postInvoice($invoice);

        return $this->json([
            'invoice' => InvoiceView::fromEntity($invoice),
            'accounting' => array_map(AccountingEntryView::fromEntity(...), $entries),
        ]);
    }

    #[Route('/accounting', name: 'api_invoice_accounting', methods: ['GET'])]
    public function accounting(Invoice $invoice, AccountingEntryRepository $entries): JsonResponse
    {
        $this->denyAccessUnlessGranted(BusinessVoter::ACCESS, $invoice->getBusiness());

        $views = array_map(
            AccountingEntryView::fromEntity(...),
            $entries->findByInvoice($invoice),
        );

        return $this->json(['data' => $views]);
    }
}
