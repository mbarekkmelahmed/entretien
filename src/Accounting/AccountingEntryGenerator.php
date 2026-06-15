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

    public function __construct(
        private readonly ChartOfAccounts $chartOfAccounts,
        private readonly AccountingAggregator $aggregator,
    ) {
    }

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

        $chargeHtByAccount = $this->aggregator->aggregateChargesByAccount($invoice);
        $vatByRate = $this->aggregator->aggregateVatByRate($invoice);

        $context = new EntryContext($invoice, self::JOURNAL_CODE, self::JOURNAL_LIBELLE);
        $entries = [];
        $totalDebitCents = 0;

        // Débit : comptes de charge (regroupés, ordre déterministe par compte).
        foreach ($chargeHtByAccount as $account => $htCents) {
            $account = (string) $account; // PHP recaste les clés « numériques » en int.
            $entries[] = $context->debit(
                $account,
                $this->chartOfAccounts->getChargeLabel($account),
                $htCents,
            );
            $totalDebitCents += $htCents;
        }

        // Débit : TVA déductible (une écriture par taux).
        foreach ($vatByRate as ['rate' => $rate, 'amount' => $vatCents]) {
            $entries[] = $context->debit(
                $this->chartOfAccounts->getVatAccount($rate),
                $this->chartOfAccounts->getVatLabel(),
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
}
