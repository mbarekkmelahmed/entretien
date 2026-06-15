<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AccountingEntry;
use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\Invoice;
use App\Entity\Supplier;
use PHPUnit\Framework\TestCase;

final class AccountingEntryTest extends TestCase
{
    public function testPreUpdateGuardForbidsModification(): void
    {
        $entry = $this->makeEntry();

        $this->expectException(\LogicException::class);
        // Le hook PreUpdate refuse toute modification persistée (piste d'audit).
        $entry->preventUpdate();
    }

    public function testReversalInvertsDirectionAndKeepsAmount(): void
    {
        $original = $this->makeEntry();

        $reversal = AccountingEntry::reversalOf($original, new \DateTimeImmutable('2025-02-01'), 99);

        self::assertSame($original->getAmountCents(), $reversal->getAmountCents());
        self::assertNotSame($original->isDebit(), $reversal->isDebit());
        self::assertStringStartsWith('Annulation -', $reversal->getLibelle());
        self::assertSame($original->getBusinessId(), $reversal->getBusinessId());
    }

    private function makeEntry(): AccountingEntry
    {
        $cabinet = new Cabinet('Cabinet Test');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $supplier = new Supplier('73228293200019', 'EDF', '401EDF00');
        $invoice = new Invoice('FAC-TEST-1', new \DateTimeImmutable('2025-01-15'), $supplier, $business);

        return new AccountingEntry(
            $invoice,
            '607000',
            'Achats de marchandises',
            'ACH',
            'Achats',
            'Achat fournitures',
            12_000,
            true,
            new \DateTimeImmutable('2025-01-15'),
            1,
            'FAC-TEST-1',
            42,
        );
    }
}
