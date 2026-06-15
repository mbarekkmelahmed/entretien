<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\InvoiceStatus;
use PHPUnit\Framework\TestCase;

final class InvoiceStatusTest extends TestCase
{
    public function testAllowedTransitions(): void
    {
        self::assertTrue(InvoiceStatus::Received->canTransitionTo(InvoiceStatus::ToValidate));
        self::assertTrue(InvoiceStatus::ToValidate->canTransitionTo(InvoiceStatus::Validated));
        self::assertTrue(InvoiceStatus::ToValidate->canTransitionTo(InvoiceStatus::Rejected));
        self::assertTrue(InvoiceStatus::Validated->canTransitionTo(InvoiceStatus::Posted));
    }

    public function testForbiddenTransitions(): void
    {
        self::assertFalse(InvoiceStatus::Received->canTransitionTo(InvoiceStatus::Posted));
        self::assertFalse(InvoiceStatus::Received->canTransitionTo(InvoiceStatus::Validated));
        self::assertFalse(InvoiceStatus::Validated->canTransitionTo(InvoiceStatus::Rejected));
        self::assertFalse(InvoiceStatus::ToValidate->canTransitionTo(InvoiceStatus::Posted));
    }

    public function testTerminalStatesAreFinal(): void
    {
        self::assertTrue(InvoiceStatus::Posted->isFinal());
        self::assertTrue(InvoiceStatus::Rejected->isFinal());
        self::assertFalse(InvoiceStatus::Received->isFinal());
        self::assertSame([], InvoiceStatus::Posted->allowedTransitions());
    }
}
