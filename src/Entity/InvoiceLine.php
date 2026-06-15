<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\VatRate;
use App\Repository\InvoiceLineRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne de facture. Le prix unitaire HT est stocké en centimes ; la quantité
 * est exprimée en millièmes pour autoriser les fractions (ex. 1,5 → 1500).
 */
#[ORM\Entity(repositoryClass: InvoiceLineRepository::class)]
#[ORM\Index(fields: ['invoice'], name: 'idx_invoice_line_invoice')]
class InvoiceLine
{
    /**
     * Échelle de la quantité : 1 unité = 1000 (3 décimales).
     */
    public const QUANTITY_SCALE = 1000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Invoice::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Invoice $invoice = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $description;

    #[ORM\Column]
    #[Assert\Positive]
    private int $quantity;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $unitPriceHtCents;

    #[ORM\Column(type: 'string', length: 5, enumType: VatRate::class)]
    private VatRate $vatRate;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    private string $comptePcgCharge;

    /**
     * @param int $quantity Quantité en millièmes (cf. self::QUANTITY_SCALE)
     */
    public function __construct(
        string $description,
        int $quantity,
        int $unitPriceHtCents,
        VatRate $vatRate,
        string $comptePcgCharge,
    ) {
        $this->description = $description;
        $this->quantity = $quantity;
        $this->unitPriceHtCents = $unitPriceHtCents;
        $this->vatRate = $vatRate;
        $this->comptePcgCharge = $comptePcgCharge;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): self
    {
        $this->invoice = $invoice;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getUnitPriceHtCents(): int
    {
        return $this->unitPriceHtCents;
    }

    public function setUnitPriceHtCents(int $unitPriceHtCents): self
    {
        $this->unitPriceHtCents = $unitPriceHtCents;

        return $this;
    }

    public function getVatRate(): VatRate
    {
        return $this->vatRate;
    }

    public function setVatRate(VatRate $vatRate): self
    {
        $this->vatRate = $vatRate;

        return $this;
    }

    public function getComptePcgCharge(): string
    {
        return $this->comptePcgCharge;
    }

    public function setComptePcgCharge(string $comptePcgCharge): self
    {
        $this->comptePcgCharge = $comptePcgCharge;

        return $this;
    }

    /**
     * Montant HT de la ligne en centimes (quantité × PU HT).
     */
    public function getLineHtCents(): int
    {
        return (int) round($this->quantity * $this->unitPriceHtCents / self::QUANTITY_SCALE);
    }

    /**
     * Montant de TVA de la ligne en centimes.
     */
    public function getLineVatCents(): int
    {
        return $this->vatRate->vatOn($this->getLineHtCents());
    }

    /**
     * Montant TTC de la ligne en centimes.
     */
    public function getLineTtcCents(): int
    {
        return $this->getLineHtCents() + $this->getLineVatCents();
    }
}
