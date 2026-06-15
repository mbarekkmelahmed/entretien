<?php

declare(strict_types=1);

namespace App\Fec;

use App\Entity\Business;
use App\Repository\AccountingEntryRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Produit, en flux et à mémoire constante, les lignes d'un Fichier des Écritures
 * Comptables (FEC) pour une entreprise et un exercice donnés.
 *
 * Constant en mémoire :
 *   - les écritures sont lues une à une via un curseur ({@see AccountingEntryRepository::streamForFec()}) ;
 *   - l'« identity map » de Doctrine est purgée par lots pour ne pas croître ;
 *   - les lignes sont produites par un générateur (jamais accumulées).
 */
final class FecExporter
{
    /** Purge l'EntityManager tous les N enregistrements. */
    private const BATCH_SIZE = 500;

    public function __construct(
        private readonly AccountingEntryRepository $entries,
        private readonly EntityManagerInterface $em,
        private readonly FecLineFormatter $formatter,
    ) {
    }

    /**
     * @return \Generator<string> lignes FEC en UTF-8, en-tête en premier, sans
     *                            séparateur de ligne (ajouté par l'écrivain)
     */
    public function export(Business $business, int $year): \Generator
    {
        yield $this->formatter->header();

        $businessId = (int) $business->getId();

        // Numéro d'écriture : un compteur par journal et par mois (ex. ACH-202401-1),
        // partagé par toutes les lignes d'une même écriture (même pièce contiguë).
        $counters = [];
        $previousPiece = null;
        $ecritureNum = '';
        $processed = 0;

        foreach ($this->entries->streamForFec($businessId, $year) as $entry) {
            if ($entry->getPieceRef() !== $previousPiece) {
                $previousPiece = $entry->getPieceRef();
                $period = $entry->getEntryDate()->format('Ym');
                $key = $entry->getJournalCode().'-'.$period;
                $counters[$key] = ($counters[$key] ?? 0) + 1;
                $ecritureNum = sprintf('%s-%s-%d', $entry->getJournalCode(), $period, $counters[$key]);
            }

            yield $this->formatter->format($entry, $ecritureNum);

            if (0 === (++$processed % self::BATCH_SIZE)) {
                // Détache les écritures déjà sérialisées : mémoire bornée.
                $this->em->clear();
            }
        }
    }
}
