<?php

declare(strict_types=1);

namespace App\Accounting\Exception;

use App\Entity\Invoice;
use App\Enum\InvoiceStatus;

/**
 * Levée lorsqu'on tente de générer les écritures comptables d'une facture
 * qui n'est pas au statut {@see InvoiceStatus::Validated}.
 */
final class InvoiceNotValidatedException extends \DomainException
{
    public static function forInvoice(Invoice $invoice): self
    {
        return new self(sprintf(
            'La facture « %s » doit être au statut « %s » pour générer ses écritures comptables (statut actuel : « %s »).',
            $invoice->getNumber(),
            InvoiceStatus::Validated->value,
            $invoice->getStatus()->value,
        ));
    }
}
