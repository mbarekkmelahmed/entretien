<?php

declare(strict_types=1);

namespace App\Dto\Response;

use App\Entity\InvoiceLine;

/**
 * Représentation de sortie d'une ligne de facture. Montants en centimes,
 * quantité ré-exprimée en unités.
 */
final class InvoiceLineView
{
    public function __construct(
        public readonly int $id,
        public readonly string $description,
        public readonly float $quantity,
        public readonly int $unitPriceHtCents,
        public readonly float $vatRate,
        public readonly string $comptePcgCharge,
        public readonly int $lineHtCents,
        public readonly int $lineVatCents,
        public readonly int $lineTtcCents,
    ) {
    }

    public static function fromEntity(InvoiceLine $line): self
    {
        return new self(
            id: (int) $line->getId(),
            description: $line->getDescription(),
            quantity: $line->getQuantity() / InvoiceLine::QUANTITY_SCALE,
            unitPriceHtCents: $line->getUnitPriceHtCents(),
            vatRate: $line->getVatRate()->rate(),
            comptePcgCharge: $line->getComptePcgCharge(),
            lineHtCents: $line->getLineHtCents(),
            lineVatCents: $line->getLineVatCents(),
            lineTtcCents: $line->getLineTtcCents(),
        );
    }
}
