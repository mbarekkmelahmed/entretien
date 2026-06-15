<?php

declare(strict_types=1);

namespace App\Dto\Response;

use App\Entity\Invoice;

/**
 * Représentation de sortie d'une facture et de ses lignes.
 */
final class InvoiceView
{
    /**
     * @param list<InvoiceLineView> $lines
     */
    public function __construct(
        public readonly int $id,
        public readonly string $number,
        public readonly string $date,
        public readonly string $status,
        public readonly string $statusLabel,
        public readonly int $businessId,
        public readonly int $supplierId,
        public readonly string $supplierName,
        public readonly int $totalHtCents,
        public readonly int $totalVatCents,
        public readonly int $totalTtcCents,
        public readonly array $lines,
    ) {
    }

    public static function fromEntity(Invoice $invoice): self
    {
        $lines = [];
        foreach ($invoice->getLines() as $line) {
            $lines[] = InvoiceLineView::fromEntity($line);
        }

        return new self(
            id: (int) $invoice->getId(),
            number: $invoice->getNumber(),
            date: $invoice->getDate()->format('Y-m-d'),
            status: $invoice->getStatus()->value,
            statusLabel: $invoice->getStatus()->label(),
            businessId: (int) $invoice->getBusiness()->getId(),
            supplierId: (int) $invoice->getSupplier()->getId(),
            supplierName: $invoice->getSupplier()->getRaisonSociale(),
            totalHtCents: $invoice->getTotalHtCents(),
            totalVatCents: $invoice->getTotalVatCents(),
            totalTtcCents: $invoice->getTotalTtcCents(),
            lines: $lines,
        );
    }
}
