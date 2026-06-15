<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Entity\Supplier;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    public function testRecomputeTotalsFromLines(): void
    {
        $invoice = $this->makeInvoice();

        // 2 × 125,00 € HT à 20 % = 250,00 € HT / 50,00 € TVA.
        $invoice->addLine(new InvoiceLine('Service', 2 * InvoiceLine::QUANTITY_SCALE, 12_500, VatRate::Standard, '611000'));
        // 1 × 40,00 € HT à 5,5 % = 40,00 € HT / 2,20 € TVA.
        $invoice->addLine(new InvoiceLine('Fournitures', 1 * InvoiceLine::QUANTITY_SCALE, 4_000, VatRate::Reduced, '606400'));

        self::assertSame(29_000, $invoice->getTotalHtCents());
        self::assertSame(5_220, $invoice->getTotalVatCents());
        self::assertSame(34_220, $invoice->getTotalTtcCents());
    }

    public function testChangeStatusFollowsStateMachine(): void
    {
        $invoice = $this->makeInvoice();

        $invoice->changeStatus(InvoiceStatus::ToValidate)
            ->changeStatus(InvoiceStatus::Validated)
            ->changeStatus(InvoiceStatus::Posted);

        self::assertSame(InvoiceStatus::Posted, $invoice->getStatus());
    }

    public function testIllegalTransitionThrows(): void
    {
        $invoice = $this->makeInvoice();

        $this->expectException(\DomainException::class);
        $invoice->changeStatus(InvoiceStatus::Posted);
    }

    private function makeInvoice(): Invoice
    {
        $cabinet = new Cabinet('Cabinet Test');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $supplier = new Supplier('73228293200019', 'EDF', '401EDF00');

        return new Invoice('FAC-TEST-1', new \DateTimeImmutable('2025-01-15'), $supplier, $business);
    }
}
