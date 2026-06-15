<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\InvoiceStatus;
use App\Repository\InvoiceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Facture fournisseur. Les montants sont stockés en centimes (entiers) pour
 * garantir l'exactitude comptable. Le statut suit la machine à états portée
 * par {@see InvoiceStatus}.
 */
#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_invoice_number', fields: ['number'])]
#[ORM\Index(fields: ['status'], name: 'idx_invoice_status')]
#[ORM\Index(fields: ['business'], name: 'idx_invoice_business')]
#[ORM\Index(fields: ['supplier'], name: 'idx_invoice_supplier')]
#[ORM\Index(fields: ['date'], name: 'idx_invoice_date')]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    private string $number;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: 'string', length: 20, enumType: InvoiceStatus::class)]
    private InvoiceStatus $status;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Supplier $supplier;

    #[ORM\ManyToOne(targetEntity: Business::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Business $business;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $totalHtCents = 0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $totalVatCents = 0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $totalTtcCents = 0;

    /** @var Collection<int, InvoiceLine> */
    #[ORM\OneToMany(
        targetEntity: InvoiceLine::class,
        mappedBy: 'invoice',
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    private Collection $lines;

    public function __construct(
        string $number,
        \DateTimeImmutable $date,
        Supplier $supplier,
        Business $business,
        InvoiceStatus $status = InvoiceStatus::Received,
    ) {
        $this->number = $number;
        $this->date = $date;
        $this->supplier = $supplier;
        $this->business = $business;
        $this->status = $status;
        $this->lines = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function setNumber(string $number): self
    {
        $this->ensureNotPosted();
        $this->number = $number;

        return $this;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(\DateTimeImmutable $date): self
    {
        $this->ensureNotPosted();
        $this->date = $date;

        return $this;
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    /**
     * Applique une transition de statut en respectant la machine à états.
     *
     * @throws \DomainException si la transition n'est pas autorisée
     */
    public function changeStatus(InvoiceStatus $target): self
    {
        if (!$this->status->canTransitionTo($target)) {
            throw new \DomainException(sprintf(
                'Transition de statut interdite : %s → %s.',
                $this->status->value,
                $target->value,
            ));
        }

        $this->status = $target;

        return $this;
    }

    public function getSupplier(): Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(Supplier $supplier): self
    {
        $this->ensureNotPosted();
        $this->supplier = $supplier;

        return $this;
    }

    public function getBusiness(): Business
    {
        return $this->business;
    }

    public function setBusiness(Business $business): self
    {
        $this->ensureNotPosted();
        $this->business = $business;

        return $this;
    }

    public function getTotalHtCents(): int
    {
        return $this->totalHtCents;
    }

    public function getTotalVatCents(): int
    {
        return $this->totalVatCents;
    }

    public function getTotalTtcCents(): int
    {
        return $this->totalTtcCents;
    }

    /** @return Collection<int, InvoiceLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(InvoiceLine $line): self
    {
        $this->ensureNotPosted();
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setInvoice($this);
            $this->recomputeTotals();
        }

        return $this;
    }

    public function removeLine(InvoiceLine $line): self
    {
        $this->ensureNotPosted();
        if ($this->lines->removeElement($line)) {
            $this->recomputeTotals();
        }

        return $this;
    }

    /**
     * Recalcule les totaux HT / TVA / TTC (en centimes) à partir des lignes.
     */
    public function recomputeTotals(): self
    {
        $ht = 0;
        $vat = 0;

        foreach ($this->lines as $line) {
            $ht += $line->getLineHtCents();
            $vat += $line->getLineVatCents();
        }

        $this->totalHtCents = $ht;
        $this->totalVatCents = $vat;
        $this->totalTtcCents = $ht + $vat;

        return $this;
    }

    /**
     * Garantit que la facture n'est pas encore comptabilisée avant toute modification.
     *
     * @throws \LogicException si la facture est au statut "Posted"
     */
    private function ensureNotPosted(): void
    {
        if (InvoiceStatus::Posted === $this->status) {
            throw new \LogicException('Une facture comptabilisée (Posted) ne peut plus être modifiée afin de garantir l\'intégrité de la piste d\'audit.');
        }
    }
}
