<?php

declare(strict_types=1);

namespace App\Tests\Accounting;

use App\Accounting\AccountingAggregator;
use App\Accounting\AccountingEntryGenerator;
use App\Accounting\ChartOfAccounts;
use App\Accounting\Exception\InvoiceNotValidatedException;
use App\Accounting\Exception\UnbalancedAccountingEntriesException;
use App\Entity\AccountingEntry;
use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Entity\Supplier;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;

final class AccountingEntryGeneratorTest extends TestCase
{
    private AccountingEntryGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new AccountingEntryGenerator(
            new ChartOfAccounts(),
            new AccountingAggregator()
        );
    }

    /**
     * Cas nominal : 1 000,00 € HT à 20 % de TVA.
     *
     *   Débit  607000  1 000,00 €
     *   Débit  445660    200,00 €
     *   Crédit 401XXXX 1 200,00 €
     */
    public function testNominalInvoiceWithStandardVat(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 100_000, VatRate::Standard),
        ]);

        $entries = $this->generator->generate($invoice);

        self::assertCount(3, $entries);

        $charge = $this->entryFor($entries, '607000');
        self::assertTrue($charge->isDebit());
        self::assertSame(100_000, $charge->getAmountCents());
        self::assertSame('Achats de marchandises', $charge->getLibelleCompte());

        $vat = $this->entryFor($entries, '445660');
        self::assertTrue($vat->isDebit());
        self::assertSame(20_000, $vat->getAmountCents());

        $supplier = $this->entryFor($entries, '401TEST0');
        self::assertFalse($supplier->isDebit());
        self::assertSame(120_000, $supplier->getAmountCents());

        $this->assertBalanced($entries);
    }

    /**
     * Cas multi-TVA : deux lignes à des taux différents (5,5 % et 20 %)
     * génèrent une écriture de TVA déductible par taux, sur le bon compte.
     */
    public function testInvoiceWithMultipleVatRatesProducesOneVatEntryPerRate(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 100_000, VatRate::Reduced),  // 1 000,00 € à 5,5 % → 55,00 €
            $this->line('606400', 50_000, VatRate::Standard),  //   500,00 € à 20 %  → 100,00 €
        ]);

        $entries = $this->generator->generate($invoice);

        // 2 charges + 2 TVA + 1 fournisseur.
        self::assertCount(5, $entries);

        self::assertSame(5_500, $this->entryFor($entries, '445661')->getAmountCents());  // TVA 5,5 %
        self::assertSame(10_000, $this->entryFor($entries, '445660')->getAmountCents()); // TVA 20 %

        self::assertSame(165_500, $this->entryFor($entries, '401TEST0')->getAmountCents());

        $this->assertBalanced($entries);
    }

    /**
     * Regroupement : deux lignes sur le même compte de charge sont cumulées
     * en une seule écriture (idem pour la TVA du même taux).
     */
    public function testLinesOnSameChargeAccountAreGrouped(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 60_000, VatRate::Standard), // 600,00 €
            $this->line('607000', 40_000, VatRate::Standard), // 400,00 €
        ]);

        $entries = $this->generator->generate($invoice);

        $chargeEntries = array_filter($entries, static fn (AccountingEntry $e): bool => '607000' === $e->getCompte());
        self::assertCount(1, $chargeEntries, 'Les lignes du même compte de charge doivent être regroupées.');
        self::assertSame(100_000, reset($chargeEntries)->getAmountCents());

        // Les deux lignes au même taux ne produisent qu'une écriture de TVA.
        $vatEntries = array_filter($entries, static fn (AccountingEntry $e): bool => '445660' === $e->getCompte());
        self::assertCount(1, $vatEntries);
        self::assertSame(20_000, reset($vatEntries)->getAmountCents());

        self::assertCount(3, $entries);
        $this->assertBalanced($entries);
    }

    /**
     * TVA à 0 % : aucune écriture de TVA n'est générée.
     */
    public function testZeroVatProducesNoVatEntry(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 100_000, VatRate::Zero),
        ]);

        $entries = $this->generator->generate($invoice);

        self::assertCount(2, $entries, 'Une ligne à 0 % ne doit produire que charge + fournisseur.');

        $vatEntries = array_filter(
            $entries,
            static fn (AccountingEntry $e): bool => str_starts_with($e->getCompte(), '44566'),
        );
        self::assertSame([], $vatEntries, 'Aucune écriture de TVA ne doit être générée à 0 %.');

        self::assertSame(100_000, $this->entryFor($entries, '401TEST0')->getAmountCents());
        $this->assertBalanced($entries);
    }

    /**
     * Exception métier : la facture doit être au statut « validated ».
     */
    public function testThrowsWhenInvoiceIsNotValidated(): void
    {
        $invoice = $this->makeInvoice([
            $this->line('607000', 100_000, VatRate::Standard),
        ]);
        // Statut par défaut : Received → non validée.
        self::assertSame(InvoiceStatus::Received, $invoice->getStatus());

        $this->expectException(InvoiceNotValidatedException::class);
        $this->generator->generate($invoice);
    }

    /**
     * Exception métier : déséquilibre débit/crédit détecté (totaux corrompus).
     */
    public function testThrowsWhenEntriesAreUnbalanced(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 100_000, VatRate::Standard),
        ]);

        // On corrompt le TTC stocké pour simuler des totaux désynchronisés des lignes.
        $this->setPrivate($invoice, 'totalTtcCents', 999_999);

        $this->expectException(UnbalancedAccountingEntriesException::class);
        $this->generator->generate($invoice);
    }

    /**
     * Absence d'effets de bord : les écritures sont retournées non persistées
     * (aucun identifiant attribué, le service ne dépendant d'aucun gestionnaire
     * de persistance).
     */
    public function testEntriesAreReturnedWithoutBeingPersisted(): void
    {
        $invoice = $this->makeValidatedInvoice([
            $this->line('607000', 100_000, VatRate::Standard),
        ]);

        $entries = $this->generator->generate($invoice);

        foreach ($entries as $entry) {
            self::assertNull($entry->getId(), 'Une écriture générée ne doit pas être persistée.');
        }
    }

    // --- Helpers ---------------------------------------------------------

    /**
     * @param list<InvoiceLine> $lines
     */
    private function makeValidatedInvoice(array $lines): Invoice
    {
        $invoice = $this->makeInvoice($lines);
        $invoice->changeStatus(InvoiceStatus::ToValidate);
        $invoice->changeStatus(InvoiceStatus::Validated);

        return $invoice;
    }

    /**
     * @param list<InvoiceLine> $lines
     */
    private function makeInvoice(array $lines): Invoice
    {
        $cabinet = new Cabinet('Cabinet Test');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $this->setPrivate($business, 'id', 7);
        $supplier = new Supplier('73228293200019', 'EDF', '401TEST0');

        $invoice = new Invoice('FAC-2026-001', new \DateTimeImmutable('2026-01-15'), $supplier, $business);
        foreach ($lines as $line) {
            $invoice->addLine($line);
        }

        return $invoice;
    }

    /**
     * Construit une ligne dont le montant HT vaut exactement $htCents
     * (quantité = 1 unité, prix unitaire = $htCents).
     */
    private function line(string $comptePcgCharge, int $htCents, VatRate $vatRate): InvoiceLine
    {
        return new InvoiceLine('Ligne test', InvoiceLine::QUANTITY_SCALE, $htCents, $vatRate, $comptePcgCharge);
    }

    /**
     * @param list<AccountingEntry> $entries
     */
    private function entryFor(array $entries, string $compte): AccountingEntry
    {
        foreach ($entries as $entry) {
            if ($compte === $entry->getCompte()) {
                return $entry;
            }
        }

        self::fail(sprintf('Aucune écriture trouvée pour le compte %s.', $compte));
    }

    /**
     * @param list<AccountingEntry> $entries
     */
    private function assertBalanced(array $entries): void
    {
        $debit = 0;
        $credit = 0;
        foreach ($entries as $entry) {
            if ($entry->isDebit()) {
                $debit += $entry->getAmountCents();
            } else {
                $credit += $entry->getAmountCents();
            }
        }

        self::assertSame($debit, $credit, 'Σ débits doit être égal à Σ crédits.');
    }

    private function setPrivate(object $object, string $property, mixed $value): void
    {
        $ref = new \ReflectionProperty($object, $property);
        $ref->setValue($object, $value);
    }
}
