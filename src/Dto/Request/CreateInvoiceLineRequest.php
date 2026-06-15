<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Enum\VatRate;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne d'une facture à créer.
 *
 * - `quantity` est exprimée en unités (décimales autorisées, ex. 1.5) ;
 * - `unitPriceHtCents` est un prix unitaire HT en centimes ;
 * - `vatRate` est un taux numérique (0, 2.1, 5.5, 10 ou 20).
 */
final class CreateInvoiceLineRequest
{
    #[Assert\NotBlank(message: 'La désignation de la ligne est obligatoire.')]
    #[Assert\Length(max: 255)]
    public string $description = '';

    #[Assert\Positive(message: 'La quantité doit être strictement positive.')]
    public float $quantity = 0;

    #[Assert\PositiveOrZero(message: 'Le prix unitaire HT (en centimes) ne peut pas être négatif.')]
    public int $unitPriceHtCents = 0;

    #[Assert\Choice(
        callback: [VatRate::class, 'rates'],
        message: 'Taux de TVA invalide.',
    )]
    public float $vatRate = 0;

    #[Assert\NotBlank(message: 'Le compte de charge PCG est obligatoire.')]
    #[Assert\Regex(
        pattern: '/^6[0-9A-Z]{5}$/',
        message: 'Le compte de charge doit être un compte PCG de classe 6 (format 6XXXXX).',
    )]
    public string $comptePcgCharge = '';
}
