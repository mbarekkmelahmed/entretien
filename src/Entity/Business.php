<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BusinessRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un dossier comptable (entreprise cliente) géré par un cabinet.
 * Le SIREN sert notamment au nommage du fichier FEC.
 */
#[ORM\Entity(repositoryClass: BusinessRepository::class)]
#[ORM\Index(fields: ['siren'], name: 'idx_business_siren')]
#[ORM\Index(fields: ['cabinet'], name: 'idx_business_cabinet')]
class Business
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $raisonSociale;

    #[ORM\Column(length: 9)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^\d{9}$/', message: 'Le SIREN doit comporter exactement 9 chiffres.')]
    private string $siren;

    #[ORM\ManyToOne(targetEntity: Cabinet::class, inversedBy: 'businesses')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Cabinet $cabinet;

    public function __construct(string $raisonSociale, string $siren, Cabinet $cabinet)
    {
        $this->raisonSociale = $raisonSociale;
        $this->siren = $siren;
        $this->cabinet = $cabinet;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getSiren(): string
    {
        return $this->siren;
    }

    public function setSiren(string $siren): self
    {
        $this->siren = $siren;

        return $this;
    }

    public function getCabinet(): Cabinet
    {
        return $this->cabinet;
    }

    public function setCabinet(Cabinet $cabinet): self
    {
        $this->cabinet = $cabinet;

        return $this;
    }
}
