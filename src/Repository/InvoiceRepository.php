<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Business;
use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    /**
     * @return list<Invoice>
     */
    public function findByBusinessAndStatus(Business $business, InvoiceStatus $status): array
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.business = :business')
            ->andWhere('i.status = :status')
            ->setParameter('business', $business)
            ->setParameter('status', $status)
            ->orderBy('i.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Liste paginée et filtrée des factures d'une entreprise. Renvoie un
     * {@see Paginator} (itérable + dénombrable) afin de calculer le total sans
     * seconde requête côté appelant.
     *
     * @return Paginator<Invoice>
     */
    public function paginateForBusiness(
        Business $business,
        ?InvoiceStatus $status,
        ?\DateTimeImmutable $from,
        ?\DateTimeImmutable $to,
        int $page,
        int $limit,
    ): Paginator {
        $qb = $this->createQueryBuilder('i')
            ->addSelect('s', 'b')
            ->innerJoin('i.supplier', 's')
            ->innerJoin('i.business', 'b')
            ->andWhere('i.business = :business')
            ->setParameter('business', $business)
            ->orderBy('i.date', 'DESC')
            ->addOrderBy('i.id', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $limit))
            ->setMaxResults($limit);

        if (null !== $status) {
            $qb->andWhere('i.status = :status')->setParameter('status', $status);
        }

        if (null !== $from) {
            $qb->andWhere('i.date >= :from')->setParameter('from', $from);
        }

        if (null !== $to) {
            $qb->andWhere('i.date <= :to')->setParameter('to', $to);
        }

        // Pas de fetch-join de collection : le tri/limite porte sur la racine.
        return new Paginator($qb->getQuery(), fetchJoinCollection: false);
    }
}
