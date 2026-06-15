<?php

declare(strict_types=1);

namespace App\Service;

use App\Accounting\AccountingEntryGenerator;
use App\Dto\Request\CreateInvoiceRequest;
use App\Dto\Request\InvoiceListQuery;
use App\Dto\Response\InvoiceView;
use App\Dto\Response\PaginatedResponse;
use App\Entity\AccountingEntry;
use App\Entity\Business;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;
use App\Repository\InvoiceRepository;
use App\Repository\SupplierRepository;
use App\Service\Exception\SupplierNotFoundException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Logique métier des factures fournisseurs : listing filtré, création
 * (totaux recalculés), transitions de statut et intégration comptable.
 *
 * Les contrôleurs restent fins : ils délèguent ici toute la logique et la
 * gestion transactionnelle.
 */
final class InvoiceService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InvoiceRepository $invoices,
        private readonly SupplierRepository $suppliers,
        private readonly AccountingEntryGenerator $entryGenerator,
    ) {
    }

    /**
     * @return PaginatedResponse<InvoiceView>
     */
    public function listInvoices(Business $business, InvoiceListQuery $query): PaginatedResponse
    {
        $paginator = $this->invoices->paginateForBusiness(
            $business,
            $query->statusEnum(),
            $query->from,
            $query->to,
            $query->page,
            $query->limit,
        );

        $data = [];
        foreach ($paginator as $invoice) {
            $data[] = InvoiceView::fromEntity($invoice);
        }

        return PaginatedResponse::create(
            $data,
            \count($paginator),
            $query->page,
            $query->limit,
        );
    }

    /**
     * Crée une facture et ses lignes. Les totaux HT/TVA/TTC sont recalculés à
     * partir des lignes ; l'opération est atomique.
     *
     * @throws SupplierNotFoundException si le fournisseur référencé n'existe pas
     */
    public function createInvoice(Business $business, CreateInvoiceRequest $request): Invoice
    {
        $supplier = $this->suppliers->find($request->supplierId);
        if (null === $supplier) {
            throw SupplierNotFoundException::withId($request->supplierId);
        }

        return $this->em->wrapInTransaction(function () use ($business, $request, $supplier): Invoice {
            $invoice = new Invoice(
                $request->number,
                $request->date ?? throw new \LogicException('La date doit être validée en amont.'),
                $supplier,
                $business,
            );

            foreach ($request->lines as $lineRequest) {
                $invoice->addLine(new InvoiceLine(
                    $lineRequest->description,
                    (int) round($lineRequest->quantity * InvoiceLine::QUANTITY_SCALE),
                    $lineRequest->unitPriceHtCents,
                    VatRate::fromRate($lineRequest->vatRate),
                    $lineRequest->comptePcgCharge,
                ));
            }

            $this->em->persist($invoice);

            return $invoice;
        });
    }

    /**
     * Fait passer la facture au statut « validated » en empruntant la machine
     * à états (received → to_validate → validated).
     *
     * @throws \DomainException si la facture n'est pas dans un état permettant la validation
     */
    public function validateInvoice(Invoice $invoice): Invoice
    {
        return $this->em->wrapInTransaction(function () use ($invoice): Invoice {
            if (InvoiceStatus::Received === $invoice->getStatus()) {
                $invoice->changeStatus(InvoiceStatus::ToValidate);
            }

            // Lève \DomainException si l'état courant n'autorise pas la validation
            // (déjà validée, comptabilisée, rejetée…).
            $invoice->changeStatus(InvoiceStatus::Validated);

            return $invoice;
        });
    }

    /**
     * Génère les écritures comptables d'une facture validée, les persiste, puis
     * fait passer la facture au statut « posted ». L'ensemble est atomique :
     * en cas d'erreur, aucune écriture n'est persistée et le statut reste inchangé.
     *
     * @return list<AccountingEntry>
     */
    public function postInvoice(Invoice $invoice): array
    {
        return $this->em->wrapInTransaction(function () use ($invoice): array {
            // Le générateur exige le statut « validated » et garantit l'équilibre
            // (Σ débit = Σ crédit), sinon il lève une exception → rollback.
            $entries = $this->entryGenerator->generate($invoice);

            foreach ($entries as $entry) {
                $this->em->persist($entry);
            }

            $invoice->changeStatus(InvoiceStatus::Posted);

            return $entries;
        });
    }
}
