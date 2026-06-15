<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SupplierRepository;
use App\Validator\Siret;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fournisseur. Le SIRET est unique et validé par l'algorithme de Luhn ;
 * le compte fournisseur suit le PCG (racine 401).
 */
#[ORM\Entity(repositoryClass: SupplierRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_supplier_siret', fields: ['siret'])]
class Supplier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 14)]
    #[Assert\NotBlank]
    #[Siret]
    private string $siret;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $raisonSociale;

    #[ORM\Column(length: 8)]
    #[Assert\NotBlank]
    #[Assert\Regex(
        pattern: '/^401[0-9A-Z]{5}$/',
        message: 'Le compte fournisseur doit suivre le format 401XXXXX.'
    )]
    private string $comptePcg;

    public function __construct(string $siret, string $raisonSociale, string $comptePcg)
    {
        $this->siret = $siret;
        $this->raisonSociale = $raisonSociale;
        $this->comptePcg = $comptePcg;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSiret(): string
    {
        return $this->siret;
    }

    public function setSiret(string $siret): self
    {
        $this->siret = $siret;

        return $this;
    }

    public function getRaisonSociale(): string
    {
        return $this->raisonSociale;
    }

    public function setRaisonSociale(string $raisonSociale): self
    {
        $this->raisonSociale = $raisonSociale;

        return $this;
    }

    public function getComptePcg(): string
    {
        return $this->comptePcg;
    }

    public function setComptePcg(string $comptePcg): self
    {
        $this->comptePcg = $comptePcg;

        return $this;
    }
}
