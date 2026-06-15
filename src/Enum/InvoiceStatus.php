<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Statut d'une facture fournisseur et machine à états associée.
 *
 * Transitions autorisées :
 *
 *   received → to_validate → validated → posted
 *                          ↘ rejected
 */
enum InvoiceStatus: string
{
    case Received = 'received';
    case ToValidate = 'to_validate';
    case Validated = 'validated';
    case Posted = 'posted';
    case Rejected = 'rejected';

    /**
     * Statuts vers lesquels une transition directe est autorisée.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Received => [self::ToValidate],
            self::ToValidate => [self::Validated, self::Rejected],
            self::Validated => [self::Posted],
            self::Posted, self::Rejected => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return \in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Valeurs « backing » de tous les statuts (utile aux contraintes de
     * validation et au filtrage de l'API).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Un statut terminal n'autorise plus aucune transition.
     */
    public function isFinal(): bool
    {
        return [] === $this->allowedTransitions();
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Reçue',
            self::ToValidate => 'À valider',
            self::Validated => 'Validée',
            self::Posted => 'Comptabilisée',
            self::Rejected => 'Rejetée',
        };
    }
}
