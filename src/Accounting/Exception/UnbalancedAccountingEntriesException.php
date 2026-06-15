<?php

declare(strict_types=1);

namespace App\Accounting\Exception;

use App\Entity\Invoice;

/**
 * Levée lorsque les écritures générées ne respectent pas le principe de la
 * partie double : Σ débits ≠ Σ crédits.
 *
 * Cette exception traduit une incohérence des données de la facture (totaux
 * désynchronisés des lignes) : aucune écriture déséquilibrée ne doit pouvoir
 * être produite, et a fortiori persistée.
 */
final class UnbalancedAccountingEntriesException extends \DomainException
{
    public static function forInvoice(Invoice $invoice, int $totalDebitCents, int $totalCreditCents): self
    {
        return new self(sprintf(
            'Écritures déséquilibrées pour la facture « %s » : débit = %d c, crédit = %d c (écart de %d c).',
            $invoice->getNumber(),
            $totalDebitCents,
            $totalCreditCents,
            $totalDebitCents - $totalCreditCents,
        ));
    }
}
