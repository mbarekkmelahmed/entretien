<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AccountingEntry;
use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccountingEntry>
 */
class AccountingEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccountingEntry::class);
    }

    /**
     * Écritures d'une entreprise pour une année donnée, triées pour le FEC
     * (par date puis numéro séquentiel). S'appuie sur l'index dénormalisé
     * (business_id, entry_date).
     *
     * @return list<AccountingEntry>
     */
    /**
     * Écritures rattachées à une facture, ordonnées par séquence d'écriture.
     *
     * @return list<AccountingEntry>
     */
    public function findByInvoice(Invoice $invoice): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.invoice = :invoice')
            ->setParameter('invoice', $invoice)
            ->orderBy('e.sequence', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForFec(int $businessId, int $year): array
    {
        return $this->fecQueryBuilder($businessId, $year)
            ->getQuery()
            ->getResult();
    }

    /**
     * Variante en flux du FEC : hydrate les écritures une à une (curseur côté
     * base) pour un export à mémoire constante, quel que soit le volume.
     *
     * @return iterable<AccountingEntry>
     */
    public function streamForFec(int $businessId, int $year): iterable
    {
        return $this->fecQueryBuilder($businessId, $year)
            ->getQuery()
            ->toIterable();
    }

    /**
     * Sélectionne les écritures d'une entreprise pour un exercice (année civile),
     * triées chronologiquement (date puis séquence) comme l'exige le FEC.
     */
    private function fecQueryBuilder(int $businessId, int $year): \Doctrine\ORM\QueryBuilder
    {
        $start = new \DateTimeImmutable(sprintf('%d-01-01', $year));
        $end = $start->modify('+1 year');

        return $this->createQueryBuilder('e')
            ->andWhere('e.businessId = :businessId')
            ->andWhere('e.entryDate >= :start')
            ->andWhere('e.entryDate < :end')
            ->setParameter('businessId', $businessId)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('e.entryDate', 'ASC')
            ->addOrderBy('e.sequence', 'ASC');
    }
}
