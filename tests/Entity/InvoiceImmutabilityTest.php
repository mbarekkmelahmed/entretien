<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Business;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Entity\Supplier;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;

class InvoiceImmutabilityTest extends TestCase
{
    private Invoice $invoice;

    protected function setUp(): void
    {
        $business = $this->createMock(Business::class);
        $supplier = $this->createMock(Supplier::class);

        $this->invoice = new Invoice(
            'INV-001',
            new \DateTimeImmutable(),
            $supplier,
            $business,
            InvoiceStatus::Received
        );
    }

    public function testCanModifyInvoiceWhenNotPosted(): void
    {
        $this->invoice->setNumber('INV-NEW');
        $this->assertEquals('INV-NEW', $this->invoice->getNumber());

        $line = new InvoiceLine('Desc', 1000, 1000, VatRate::Standard, '607000');
        $this->invoice->addLine($line);
        $this->assertCount(1, $this->invoice->getLines());
    }

    public function testCannotModifyNumberWhenPosted(): void
    {
        $this->invoice->changeStatus(InvoiceStatus::ToValidate);
        $this->invoice->changeStatus(InvoiceStatus::Validated);
        $this->invoice->changeStatus(InvoiceStatus::Posted);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('piste d\'audit');

        $this->invoice->setNumber('INV-FORBIDDEN');
    }

    public function testCannotAddLineWhenPosted(): void
    {
        $this->invoice->changeStatus(InvoiceStatus::ToValidate);
        $this->invoice->changeStatus(InvoiceStatus::Validated);
        $this->invoice->changeStatus(InvoiceStatus::Posted);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('piste d\'audit');

        $line = new InvoiceLine('Desc', 1000, 1000, VatRate::Standard, '607000');
        $this->invoice->addLine($line);
    }

    public function testCannotRemoveLineWhenPosted(): void
    {
        $line = new InvoiceLine('Desc', 1000, 1000, VatRate::Standard, '607000');
        $this->invoice->addLine($line);

        $this->invoice->changeStatus(InvoiceStatus::ToValidate);
        $this->invoice->changeStatus(InvoiceStatus::Validated);
        $this->invoice->changeStatus(InvoiceStatus::Posted);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('piste d\'audit');

        $this->invoice->removeLine($line);
    }

    public function testCannotSetSupplierWhenPosted(): void
    {
        $this->invoice->changeStatus(InvoiceStatus::ToValidate);
        $this->invoice->changeStatus(InvoiceStatus::Validated);
        $this->invoice->changeStatus(InvoiceStatus::Posted);

        $this->expectException(\LogicException::class);
        $this->invoice->setSupplier($this->createMock(Supplier::class));
    }
}
