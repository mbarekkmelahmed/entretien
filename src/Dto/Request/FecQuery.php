<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètre de l'export FEC (GET /api/businesses/{id}/fec?year=YYYY).
 *
 * `year` désigne l'exercice (année civile). La valeur par défaut 0 est invalide
 * et force l'utilisateur à fournir une année.
 */
final class FecQuery
{
    #[Assert\NotBlank(message: "L'année de l'exercice (year) est obligatoire.")]
    #[Assert\Range(
        min: 2000,
        max: 2100,
        notInRangeMessage: "L'année doit être comprise entre {{ min }} et {{ max }}.",
    )]
    public int $year = 0;
}
