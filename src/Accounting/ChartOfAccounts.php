<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Enum\VatRate;

/**
 * Gère la connaissance du Plan Comptable Général (PCG) et les libellés associés.
 */
final class ChartOfAccounts
{
    private const VAT_DEDUCTIBLE_ACCOUNTS = [
        VatRate::Super->value => '445663',        // 2,1 %
        VatRate::Reduced->value => '445661',      // 5,5 %
        VatRate::Intermediate->value => '445662', // 10 %
        VatRate::Standard->value => '445660',     // 20 %
    ];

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

    public function getVatAccount(VatRate $rate): string
    {
        return self::VAT_DEDUCTIBLE_ACCOUNTS[$rate->value] ?? throw new \InvalidArgumentException('Pas de compte de TVA pour ce taux.');
    }

    public function getVatLabel(): string
    {
        return 'TVA déductible sur achats';
    }

    public function getChargeLabel(string $account): string
    {
        return self::CHARGE_ACCOUNT_LABELS[$account] ?? 'Achats';
    }
}
