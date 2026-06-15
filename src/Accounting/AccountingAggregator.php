<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Entity\Invoice;
use App\Enum\VatRate;

/**
 * Service spécialisé dans l'agrégation des données d'une facture pour la comptabilité.
 */
final class AccountingAggregator
{
    /**
     * Cumule le montant HT par compte de charge, trié par numéro de compte.
     *
     * @return array<string, int> compte PCG => montant HT en centimes
     */
    public function aggregateChargesByAccount(Invoice $invoice): array
    {
        $byAccount = [];

        foreach ($invoice->getLines() as $line) {
            $account = $line->getComptePcgCharge();
            $byAccount[$account] = ($byAccount[$account] ?? 0) + $line->getLineHtCents();
        }

        // Écarte les comptes au montant nul et garantit un ordre stable.
        $byAccount = array_filter($byAccount, static fn (int $cents): bool => 0 !== $cents);
        ksort($byAccount);

        return $byAccount;
    }

    /**
     * Cumule la TVA par taux (hors 0 % et hors montants nuls), trié par taux croissant.
     *
     * @return list<array{rate: VatRate, amount: int}>
     */
    public function aggregateVatByRate(Invoice $invoice): array
    {
        /** @var array<string, array{rate: VatRate, amount: int}> $byRate */
        $byRate = [];

        foreach ($invoice->getLines() as $line) {
            $rate = $line->getVatRate();
            if (VatRate::Zero === $rate) {
                continue;
            }

            $vatCents = $line->getLineVatCents();
            if (0 === $vatCents) {
                continue;
            }

            $key = $rate->value;
            $byRate[$key] ??= ['rate' => $rate, 'amount' => 0];
            $byRate[$key]['amount'] += $vatCents;
        }

        usort($byRate, static fn (array $a, array $b): int => $a['rate']->rate() <=> $b['rate']->rate());

        return $byRate;
    }
}
