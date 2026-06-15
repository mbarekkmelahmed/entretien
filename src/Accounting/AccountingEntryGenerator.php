<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Accounting\Exception\InvoiceNotValidatedException;
use App\Accounting\Exception\UnbalancedAccountingEntriesException;
use App\Entity\AccountingEntry;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;

/**
 * Génère, à partir d'une facture fournisseur validée, les écritures comptables
 * du journal des achats selon le Plan Comptable Général (PCG).
 *
 * Schéma d'imputation (partie double) :
 *
 *   Débit   6xxxxx   Compte de charge        montant HT
 *   Débit   44566x   TVA déductible          montant TVA (par taux)
 *   Crédit  401xxxx  Fournisseur (tiers)     montant TTC
 *
 * Invariants garantis :
 *   - les lignes partageant le même compte de charge sont regroupées ;
 *   - une écriture de TVA déductible distincte est produite par taux ;
 *   - un taux à 0 % ne génère aucune écriture de TVA ;
 *   - Σ débits = Σ crédits (sinon {@see UnbalancedAccountingEntriesException}).
 *
 * Le service est sans effet de bord : il retourne les écritures sans jamais
 * les persister. La persistance relève de l'appelant.
 */
final class AccountingEntryGenerator
{
    private const JOURNAL_CODE = 'ACH';
    private const JOURNAL_LIBELLE = 'Achats';

    /**
     * Compte de TVA déductible sur achats par taux (clé = {@see VatRate::$value}).
     * Le taux 0 % est absent : il ne donne lieu à aucune écriture de TVA.
     */
    private const VAT_DEDUCTIBLE_ACCOUNTS = [
        VatRate::Super->value => '445663',        // 2,1 %
        VatRate::Reduced->value => '445661',      // 5,5 %
        VatRate::Intermediate->value => '445662', // 10 %
        VatRate::Standard->value => '445660',     // 20 %
    ];

    private const VAT_ACCOUNT_LABEL = 'TVA déductible sur achats';

    /**
     * Libellés des comptes de charge usuels. Sert à renseigner le libellé de
     * compte de l'écriture ; tout compte absent retombe sur un libellé générique.
     */
    private const CHARGE_ACCOUNT_LABELS = [
        '601000' => 'Achats de matières premières',
        '602000' => 'Achats stockés - autres approvisionnements',
        '606300' => 'Fournitures d\'entretien et de petit équipement',
        '606400' => 'Fournitures administratives',
        '607000' => 'Achats de marchandises',
        '611000' => 'Sous-traitance générale',
        '613200' => 'Locations immobilières',
        '615000' => 'Entretien et réparations',
        '622600' => 'Honoraires',
        '626000' => 'Frais postaux et de télécommunications',
    ];

    /**
     * @return list<AccountingEntry> Les écritures, dans l'ordre charges → TVA → fournisseur
     *
     * @throws InvoiceNotValidatedException          si la facture n'est pas validée
     * @throws UnbalancedAccountingEntriesException   si Σ débits ≠ Σ crédits
     */
    public function generate(Invoice $invoice): array
    {
        if (InvoiceStatus::Validated !== $invoice->getStatus()) {
            throw InvoiceNotValidatedException::forInvoice($invoice);
        }

        $chargeHtByAccount = $this->aggregateChargesByAccount($invoice);
        $vatByRate = $this->aggregateVatByRate($invoice);

        $context = new EntryContext($invoice, self::JOURNAL_CODE, self::JOURNAL_LIBELLE);
        $entries = [];
        $totalDebitCents = 0;

        // Débit : comptes de charge (regroupés, ordre déterministe par compte).
        foreach ($chargeHtByAccount as $account => $htCents) {
            $account = (string) $account; // PHP recaste les clés « numériques » en int.
            $entries[] = $context->debit(
                $account,
                self::CHARGE_ACCOUNT_LABELS[$account] ?? 'Achats',
                $htCents,
            );
            $totalDebitCents += $htCents;
        }

        // Débit : TVA déductible (une écriture par taux).
        foreach ($vatByRate as ['rate' => $rate, 'amount' => $vatCents]) {
            $entries[] = $context->debit(
                self::VAT_DEDUCTIBLE_ACCOUNTS[$rate->value],
                self::VAT_ACCOUNT_LABEL,
                $vatCents,
            );
            $totalDebitCents += $vatCents;
        }

        // Crédit : compte fournisseur, pour le TTC porté par la facture.
        $totalCreditCents = $invoice->getTotalTtcCents();

        if ($totalDebitCents !== $totalCreditCents) {
            throw UnbalancedAccountingEntriesException::forInvoice($invoice, $totalDebitCents, $totalCreditCents);
        }

        $supplier = $invoice->getSupplier();
        $entries[] = $context->credit(
            $supplier->getComptePcg(),
            'Fournisseur '.$supplier->getRaisonSociale(),
            $totalCreditCents,
        );

        return $entries;
    }

    /**
     * Cumule le montant HT par compte de charge, trié par numéro de compte.
     *
     * @return array<string, int> compte PCG => montant HT en centimes
     */
    private function aggregateChargesByAccount(Invoice $invoice): array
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
    private function aggregateVatByRate(Invoice $invoice): array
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
