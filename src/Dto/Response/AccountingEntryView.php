<?php

declare(strict_types=1);

namespace App\Dto\Response;

use App\Entity\AccountingEntry;

/**
 * Représentation de sortie d'une écriture comptable. Le sens est exposé à la
 * fois via le booléen `isDebit` et via les montants ventilés débit/crédit pour
 * faciliter la lecture côté client.
 */
final class AccountingEntryView
{
    public function __construct(
        public readonly int $id,
        public readonly string $compte,
        public readonly string $libelleCompte,
        public readonly string $journalCode,
        public readonly string $journalLibelle,
        public readonly string $libelle,
        public readonly bool $isDebit,
        public readonly int $debitCents,
        public readonly int $creditCents,
        public readonly string $entryDate,
        public readonly int $sequence,
        public readonly string $pieceRef,
    ) {
    }

    public static function fromEntity(AccountingEntry $entry): self
    {
        return new self(
            id: (int) $entry->getId(),
            compte: $entry->getCompte(),
            libelleCompte: $entry->getLibelleCompte(),
            journalCode: $entry->getJournalCode(),
            journalLibelle: $entry->getJournalLibelle(),
            libelle: $entry->getLibelle(),
            isDebit: $entry->isDebit(),
            debitCents: $entry->isDebit() ? $entry->getAmountCents() : 0,
            creditCents: $entry->isDebit() ? 0 : $entry->getAmountCents(),
            entryDate: $entry->getEntryDate()->format('Y-m-d'),
            sequence: $entry->getSequence(),
            pieceRef: $entry->getPieceRef(),
        );
    }
}
