<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Taux de TVA français applicables à une ligne de facture.
 *
 * Les valeurs 2.1 et 5.5 ne sont pas des entiers : un enum « backed » PHP
 * n'acceptant que int|string, on adosse l'enum à des chaînes et on expose
 * le taux numérique via {@see self::rate()}.
 */
enum VatRate: string
{
    case Zero = '0';
    case Super = '2.1';
    case Reduced = '5.5';
    case Intermediate = '10';
    case Standard = '20';

    /**
     * Taux en pourcentage (ex. 5.5 pour 5,5 %).
     */
    public function rate(): float
    {
        return (float) $this->value;
    }

    /**
     * Libellé d'affichage (ex. « 5,5 % »).
     */
    public function percent(): string
    {
        return str_replace('.', ',', $this->value).' %';
    }

    /**
     * Calcule le montant de TVA (en centimes) pour une base HT (en centimes),
     * arrondi au centime le plus proche.
     */
    public function vatOn(int $htCents): int
    {
        return (int) round($htCents * $this->rate() / 100);
    }

    /**
     * Liste des taux numériques autorisés (sert de source aux contraintes de
     * validation {@see \Symfony\Component\Validator\Constraints\Choice}).
     *
     * @return list<float>
     */
    public static function rates(): array
    {
        return array_map(static fn (self $case): float => $case->rate(), self::cases());
    }

    /**
     * Résout le taux numérique (ex. 5.5) vers le cas d'enum correspondant.
     *
     * @throws \ValueError si le taux n'est pas un taux de TVA autorisé
     */
    public static function fromRate(float $rate): self
    {
        foreach (self::cases() as $case) {
            if ($case->rate() === $rate) {
                return $case;
            }
        }

        throw new \ValueError(sprintf('Taux de TVA invalide : %s.', $rate));
    }
}
