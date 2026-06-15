<?php

declare(strict_types=1);

namespace App\Dto\Request;

use App\Enum\InvoiceStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste paginée des factures d'une entreprise
 * (GET /api/businesses/{id}/invoices).
 *
 * Les valeurs proviennent de la query string ; toutes les propriétés ont une
 * valeur par défaut afin que l'absence de paramètre reste valide.
 */
final class InvoiceListQuery
{
    #[Assert\Positive(message: 'Le numéro de page doit être un entier positif.')]
    public int $page = 1;

    #[Assert\Positive(message: 'La taille de page doit être un entier positif.')]
    #[Assert\LessThanOrEqual(value: 100, message: 'La taille de page ne peut pas dépasser {{ compared_value }}.')]
    public int $limit = 20;

    #[Assert\Choice(
        callback: [InvoiceStatus::class, 'values'],
        message: 'Statut invalide : « {{ value }} ».',
    )]
    public ?string $status = null;

    public ?\DateTimeImmutable $from = null;

    public ?\DateTimeImmutable $to = null;

    #[Assert\IsTrue(message: 'La date « from » doit être antérieure ou égale à « to ».')]
    public function isDateRangeConsistent(): bool
    {
        if (null === $this->from || null === $this->to) {
            return true;
        }

        return $this->from <= $this->to;
    }

    public function statusEnum(): ?InvoiceStatus
    {
        return null !== $this->status ? InvoiceStatus::from($this->status) : null;
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
