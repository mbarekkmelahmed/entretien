<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountingEntryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Écriture comptable (ligne de journal) générée à partir d'une facture intégrée.
 *
 * Principe de la piste d'audit : une écriture persistée n'est JAMAIS modifiée
 * ni supprimée. En cas d'erreur, on crée une écriture d'annulation
 * (contre-passation) via {@see self::reversalOf()}.
 *
 * En conséquence : aucun setter public, et un garde PreUpdate interdit toute
 * modification ultérieure.
 */
#[ORM\Entity(repositoryClass: AccountingEntryRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(fields: ['businessId', 'entryDate'], name: 'idx_entry_business_date')]
#[ORM\Index(fields: ['journalCode'], name: 'idx_entry_journal')]
class AccountingEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Invoice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Invoice $invoice;

    /** Numéro de compte PCG (ex. 607000, 445660, 401DUPONT). */
    #[ORM\Column(length: 20)]
    private string $compte;

    /** Libellé du compte (ex. « Achats de marchandises »). */
    #[ORM\Column(length: 255)]
    private string $libelleCompte;

    /** Code journal (ex. ACH). */
    #[ORM\Column(length: 10)]
    private string $journalCode;

    /** Libellé du journal (ex. « Achats »). */
    #[ORM\Column(length: 100)]
    private string $journalLibelle;

    /** Libellé de l'écriture. */
    #[ORM\Column(length: 255)]
    private string $libelle;

    /** Montant en centimes, strictement positif (le sens est porté par $isDebit). */
    #[ORM\Column]
    #[Assert\Positive]
    private int $amountCents;

    /** true = débit, false = crédit. */
    #[ORM\Column]
    private bool $isDebit;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $entryDate;

    /** Numéro séquentiel de l'écriture dans le journal. */
    #[ORM\Column]
    private int $sequence;

    /** Référence de la pièce justificative (numéro de facture). */
    #[ORM\Column(length: 64)]
    private string $pieceRef;

    /** Identifiant de l'entreprise — dénormalisé pour les requêtes FEC. */
    #[ORM\Column]
    private int $businessId;

    public function __construct(
        Invoice $invoice,
        string $compte,
        string $libelleCompte,
        string $journalCode,
        string $journalLibelle,
        string $libelle,
        int $amountCents,
        bool $isDebit,
        \DateTimeImmutable $entryDate,
        int $sequence,
        string $pieceRef,
        int $businessId,
    ) {
        $this->invoice = $invoice;
        $this->compte = $compte;
        $this->libelleCompte = $libelleCompte;
        $this->journalCode = $journalCode;
        $this->journalLibelle = $journalLibelle;
        $this->libelle = $libelle;
        $this->amountCents = $amountCents;
        $this->isDebit = $isDebit;
        $this->entryDate = $entryDate;
        $this->sequence = $sequence;
        $this->pieceRef = $pieceRef;
        $this->businessId = $businessId;
    }

    /**
     * Crée l'écriture d'annulation (contre-passation) d'une écriture existante :
     * mêmes éléments, sens inversé.
     */
    public static function reversalOf(
        self $original,
        \DateTimeImmutable $entryDate,
        int $sequence,
    ): self {
        return new self(
            $original->invoice,
            $original->compte,
            $original->libelleCompte,
            $original->journalCode,
            $original->journalLibelle,
            'Annulation - '.$original->libelle,
            $original->amountCents,
            !$original->isDebit,
            $entryDate,
            $sequence,
            $original->pieceRef,
            $original->businessId,
        );
    }

    #[ORM\PreUpdate]
    public function preventUpdate(): void
    {
        throw new \LogicException('Une écriture comptable ne peut pas être modifiée (piste d\'audit).');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvoice(): Invoice
    {
        return $this->invoice;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function getLibelleCompte(): string
    {
        return $this->libelleCompte;
    }

    public function getJournalCode(): string
    {
        return $this->journalCode;
    }

    public function getJournalLibelle(): string
    {
        return $this->journalLibelle;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function isDebit(): bool
    {
        return $this->isDebit;
    }

    public function getEntryDate(): \DateTimeImmutable
    {
        return $this->entryDate;
    }

    public function getSequence(): int
    {
        return $this->sequence;
    }

    public function getPieceRef(): string
    {
        return $this->pieceRef;
    }

    public function getBusinessId(): int
    {
        return $this->businessId;
    }
}
