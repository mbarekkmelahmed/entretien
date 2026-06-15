<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\VatRate;
use PHPUnit\Framework\TestCase;

final class VatRateTest extends TestCase
{
    public function testRateReturnsFloat(): void
    {
        self::assertSame(5.5, VatRate::Reduced->rate());
        self::assertSame(2.1, VatRate::Super->rate());
        self::assertSame(20.0, VatRate::Standard->rate());
        self::assertSame(0.0, VatRate::Zero->rate());
    }

    public function testVatOnRoundsToNearestCent(): void
    {
        // 100,00 € HT à 20 % => 20,00 €.
        self::assertSame(2000, VatRate::Standard->vatOn(10_000));
        // 40,00 € HT à 5,5 % => 2,20 €.
        self::assertSame(220, VatRate::Reduced->vatOn(4_000));
        // Taux 0 => pas de TVA.
        self::assertSame(0, VatRate::Zero->vatOn(4_000));
    }
}
