<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Business;
use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
