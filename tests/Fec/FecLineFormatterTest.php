<?php

declare(strict_types=1);

namespace App\Tests\Fec;

use App\Entity\AccountingEntry;
use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\Invoice;
use App\Entity\Supplier;
use App\Fec\FecLineFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FecLineFormatterTest extends TestCase
{
    public function testHeaderHasTheEighteenNormativeColumns(): void
    {
        $header = (new FecLineFormatter())->header();

        self::assertSame(18, substr_count($header, '|') + 1);
        self::assertStringStartsWith('JournalCode|JournalLib|EcritureNum|', $header);
        self::assertStringEndsWith('|Montantdevise|Idevise', $header);
    }

    public function testDebitLineFormatsFrenchAmountAndZeroCredit(): void
    {
        $line = (new FecLineFormatter())->format($this->entry(5220, true), 'ACH-202507-1');

        $columns = explode('|', $line);

        self::assertCount(18, $columns);
        self::assertSame('ACH', $columns[0]);                 // JournalCode
        self::assertSame('ACH-202507-1', $columns[2]);        // EcritureNum
        self::assertSame('20250715', $columns[3]);            // EcritureDate
        self::assertSame('445660', $columns[4]);              // CompteNum
        self::assertSame('FAC-2025-0007', $columns[8]);       // PieceRef
        self::assertSame('52,20', $columns[11]);              // Debit
        self::assertSame('0,00', $columns[12]);               // Credit
        self::assertSame('20250715', $columns[15]);           // ValidDate
    }

    public function testCreditLinePutsAmountOnCreditColumn(): void
    {
        $columns = explode('|', (new FecLineFormatter())->format($this->entry(34220, false), 'ACH-202507-1'));

        self::assertSame('0,00', $columns[11]);   // Debit
        self::assertSame('342,20', $columns[12]); // Credit
    }

    #[DataProvider('amountProvider')]
    public function testAmountUsesCommaWithoutThousandSeparator(int $cents, string $expected): void
    {
        $columns = explode('|', (new FecLineFormatter())->format($this->entry($cents, true), 'X'));

        self::assertSame($expected, $columns[11]);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function amountProvider(): iterable
    {
        yield 'cents only' => [5, '0,05'];
        yield 'round euro' => [100000, '1000,00'];
        yield 'large amount' => [123456789, '1234567,89'];
    }

    public function testFreeTextFieldsAreSanitizedFromPipe(): void
    {
        $entry = $this->entry(1000, true, 'Libellé avec | séparateur');

        $columns = explode('|', (new FecLineFormatter())->format($entry, 'X'));

        // Le « | » dans le libellé ne doit pas créer de colonne supplémentaire.
        self::assertCount(18, $columns);
        // « avec | séparateur » → le pipe (entouré d'espaces) devient un espace.
        self::assertSame('Libellé avec   séparateur', $columns[10]);
    }

    private function entry(int $amountCents, bool $isDebit, string $libelle = 'TVA déductible'): AccountingEntry
    {
        $cabinet = new Cabinet('Cabinet Test');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $supplier = new Supplier('73228293200019', 'EDF', '401EDF00');
        $invoice = new Invoice('FAC-2025-0007', new \DateTimeImmutable('2025-07-15'), $supplier, $business);

        return new AccountingEntry(
            $invoice,
            '445660',
            'TVA déductible',
            'ACH',
            'Achats',
            $libelle,
            $amountCents,
            $isDebit,
            new \DateTimeImmutable('2025-07-15'),
            1,
            'FAC-2025-0007',
            1,
        );
    }
}
