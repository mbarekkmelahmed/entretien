<?php

declare(strict_types=1);

namespace App\Dto\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Charge utile de création d'une facture (POST /api/businesses/{id}/invoices).
 *
 * L'entreprise est portée par l'URL ; les totaux HT/TVA/TTC sont recalculés
 * côté serveur à partir des lignes (jamais fournis par le client).
 */
final class CreateInvoiceRequest
{
    #[Assert\NotBlank(message: 'Le numéro de facture est obligatoire.')]
    #[Assert\Length(max: 64)]
    public string $number = '';

    #[Assert\NotNull(message: 'La date de facture est obligatoire.')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\Positive(message: 'Le fournisseur (supplier_id) est obligatoire.')]
    public int $supplierId = 0;

    /**
     * @var array<int, CreateInvoiceLineRequest>
     */
    #[Assert\NotBlank(message: 'Une facture doit comporter au moins une ligne.')]
    #[Assert\Count(min: 1, minMessage: 'Une facture doit comporter au moins une ligne.')]
    #[Assert\Valid]
    public array $lines = [];
}
