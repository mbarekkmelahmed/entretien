<?php

declare(strict_types=1);

namespace App\Fec;

use App\Entity\AccountingEntry;

/**
 * Formate une écriture comptable en une ligne FEC (18 colonnes séparées par
 * « | »), conformément à l'article A47 A-1 du LPF.
 *
 * Les chaînes produites sont en UTF-8 ; la conversion en Windows-1252 et l'ajout
 * du séparateur de ligne relèvent de {@see FecResponseFactory}.
 */
final class FecLineFormatter
{
    /**
     * Colonnes officielles du FEC, dans l'ordre normatif.
     */
    public const COLUMNS = [
        'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum',
        'CompteLib', 'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate',
        'EcritureLib', 'Debit', 'Credit', 'EcritureLet', 'DateLet', 'ValidDate',
        'Montantdevise', 'Idevise',
    ];

    private const SEPARATOR = '|';

    /**
     * Ligne d'en-tête (noms de colonnes).
     */
    public function header(): string
    {
        return implode(self::SEPARATOR, self::COLUMNS);
    }

    /**
     * @param string $ecritureNum Numéro d'écriture (partagé par toutes les lignes
     *                            d'une même écriture en partie double)
     */
    public function format(AccountingEntry $entry, string $ecritureNum): string
    {
        $date = $entry->getEntryDate()->format('Ymd');
        $amount = $this->amount($entry->getAmountCents());

        $columns = [
            $entry->getJournalCode(),                         // JournalCode
            $this->text($entry->getJournalLibelle()),         // JournalLib
            $ecritureNum,                                     // EcritureNum
            $date,                                            // EcritureDate
            $entry->getCompte(),                              // CompteNum
            $this->text($entry->getLibelleCompte()),          // CompteLib
            '',                                               // CompAuxNum (non géré : compte porté directement)
            '',                                               // CompAuxLib
            $this->text($entry->getPieceRef()),               // PieceRef
            $date,                                            // PieceDate
            $this->text($entry->getLibelle()),                // EcritureLib
            $entry->isDebit() ? $amount : '0,00',             // Debit
            $entry->isDebit() ? '0,00' : $amount,             // Credit
            '',                                               // EcritureLet (lettrage non géré)
            '',                                               // DateLet
            $date,                                            // ValidDate
            '',                                               // Montantdevise (pas de devise étrangère)
            '',                                               // Idevise
        ];

        return implode(self::SEPARATOR, $columns);
    }

    /**
     * Montant en centimes → décimal français à virgule, sans séparateur de
     * milliers (ex. 120000 → « 1200,00 »). Calcul entier : aucune imprécision
     * flottante.
     */
    private function amount(int $cents): string
    {
        $cents = abs($cents);

        return intdiv($cents, 100).','.str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }

    /**
     * Neutralise les caractères qui casseraient la structure du fichier
     * (séparateur de colonne et sauts de ligne) dans les champs libres.
     */
    private function text(string $value): string
    {
        return str_replace([self::SEPARATOR, "\r", "\n"], ' ', $value);
    }
}
