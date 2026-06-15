<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Entity\AccountingEntry;
use App\Entity\Invoice;

/**
 * Fabrique interne au générateur : porte les métadonnées communes à toutes les
 * écritures d'une même facture (journal, date, pièce, business…) et attribue
 * une séquence croissante, afin que {@see AccountingEntryGenerator} se concentre
 * sur la logique comptable plutôt que sur le câblage du constructeur (12 args).
 */
final class EntryContext
{
    private readonly \DateTimeImmutable $entryDate;
    private readonly string $pieceRef;
    private readonly string $libelle;
    private readonly int $businessId;
    private int $sequence = 0;

    public function __construct(
        private readonly Invoice $invoice,
        private readonly string $journalCode = 'ACH',
        private readonly string $journalLibelle = 'Achats',
    ) {
        $this->entryDate = $invoice->getDate();
        $this->pieceRef = $invoice->getNumber();
        $this->libelle = sprintf('%s - %s', $invoice->getNumber(), $invoice->getSupplier()->getRaisonSociale());
        $this->businessId = $invoice->getBusiness()->getId() ?? 0;
    }

    public function debit(string $compte, string $libelleCompte, int $amountCents): AccountingEntry
    {
        return $this->make($compte, $libelleCompte, $amountCents, true);
    }

    public function credit(string $compte, string $libelleCompte, int $amountCents): AccountingEntry
    {
        return $this->make($compte, $libelleCompte, $amountCents, false);
    }

    private function make(string $compte, string $libelleCompte, int $amountCents, bool $isDebit): AccountingEntry
    {
        return new AccountingEntry(
            $this->invoice,
            $compte,
            $libelleCompte,
            $this->journalCode,
            $this->journalLibelle,
            $this->libelle,
            $amountCents,
            $isDebit,
            $this->entryDate,
            ++$this->sequence,
            $this->pieceRef,
            $this->businessId,
        );
    }
}
