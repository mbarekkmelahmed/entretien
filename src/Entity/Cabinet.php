<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CabinetRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un cabinet comptable. Il regroupe plusieurs dossiers clients (Business)
 * et les utilisateurs qui y travaillent. C'est le périmètre d'isolation
 * des données (cf. Exercice 3 — Sécurité).
 */
#[ORM\Entity(repositoryClass: CabinetRepository::class)]
class Cabinet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name;

    /** @var Collection<int, Business> */
    #[ORM\OneToMany(targetEntity: Business::class, mappedBy: 'cabinet')]
    private Collection $businesses;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'cabinet')]
    private Collection $users;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->businesses = new ArrayCollection();
        $this->users = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /** @return Collection<int, Business> */
    public function getBusinesses(): Collection
    {
        return $this->businesses;
    }

    /** @return Collection<int, User> */
    public function getUsers(): Collection
    {
        return $this->users;
    }
}
