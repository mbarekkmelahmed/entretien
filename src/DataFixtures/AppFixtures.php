<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\AccountingEntry;
use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Entity\Supplier;
use App\Entity\User;
use App\Enum\InvoiceStatus;
use App\Enum\VatRate;
use App\Validator\SiretValidator;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    /** Compte de TVA déductible (PCG). */
    private const VAT_ACCOUNT = '445660';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // --- Cabinets ----------------------------------------------------
        $cabinetAlpha = new Cabinet('Cabinet Alpha');
        $cabinetBeta = new Cabinet('Cabinet Beta');
        $manager->persist($cabinetAlpha);
        $manager->persist($cabinetBeta);

        // --- Dossiers clients (entreprises) ------------------------------
        $bizDupont = new Business('Dupont SARL', '732829320', $cabinetAlpha);
        $bizMartin = new Business('Martin & Fils', '552100554', $cabinetAlpha);
        $bizLeroy = new Business('Leroy Industries', '380129866', $cabinetBeta);
        $manager->persist($bizDupont);
        $manager->persist($bizMartin);
        $manager->persist($bizLeroy);

        // --- Utilisateurs (un par cabinet) -------------------------------
        $userAlpha = new User('alice@cabinet-alpha.fr', $cabinetAlpha);
        $userAlpha->setRoles(['ROLE_ACCOUNTANT']);
        $userAlpha->setPassword($this->passwordHasher->hashPassword($userAlpha, 'password'));

        $userBeta = new User('bob@cabinet-beta.fr', $cabinetBeta);
        $userBeta->setRoles(['ROLE_ACCOUNTANT']);
        $userBeta->setPassword($this->passwordHasher->hashPassword($userBeta, 'password'));
        $manager->persist($userAlpha);
        $manager->persist($userBeta);

        // --- Fournisseurs (SIRET valides Luhn) ---------------------------
        $supplierEdf = new Supplier($this->makeSiret('7322829320001'), 'EDF', '401EDF00');
        $supplierOrange = new Supplier($this->makeSiret('3801298660002'), 'Orange Business', '401ORA00');
        $supplierManu = new Supplier($this->makeSiret('5521005540003'), 'Manutan', '401MAN00');
        $manager->persist($supplierEdf);
        $manager->persist($supplierOrange);
        $manager->persist($supplierManu);

        // On flush pour disposer des identifiants (business_id dénormalisé
        // dans les écritures comptables).
        $manager->flush();

        $suppliers = [$supplierEdf, $supplierOrange, $supplierManu];
        $businesses = [$bizDupont, $bizMartin, $bizLeroy];

        // --- 10 factures réparties sur les 5 statuts (2 par statut) ------
        $plan = [
            InvoiceStatus::Received,
            InvoiceStatus::Received,
            InvoiceStatus::ToValidate,
            InvoiceStatus::ToValidate,
            InvoiceStatus::Validated,
            InvoiceStatus::Validated,
            InvoiceStatus::Posted,
            InvoiceStatus::Posted,
            InvoiceStatus::Rejected,
            InvoiceStatus::Rejected,
        ];

        $sequenceByBusiness = [];

        foreach ($plan as $i => $targetStatus) {
            $supplier = $suppliers[$i % \count($suppliers)];
            $business = $businesses[$i % \count($businesses)];
            $date = new \DateTimeImmutable(sprintf('2025-%02d-15', ($i % 12) + 1));

            // Toujours créée à l'état "received" puis on emprunte la machine
            // à états pour atteindre le statut cible (démonstration des
            // transitions autorisées).
            $invoice = new Invoice(
                sprintf('FAC-2025-%04d', $i + 1),
                $date,
                $supplier,
                $business,
            );

            // Deux lignes avec des taux de TVA différents.
            $invoice->addLine(new InvoiceLine(
                'Prestation de service',
                2 * InvoiceLine::QUANTITY_SCALE,
                12_500, // 125,00 € HT l'unité
                VatRate::Standard,
                '611000',
            ));
            $invoice->addLine(new InvoiceLine(
                'Fournitures de bureau',
                1 * InvoiceLine::QUANTITY_SCALE,
                4_000, // 40,00 € HT
                VatRate::Reduced,
                '606400',
            ));

            $this->driveToStatus($invoice, $targetStatus);

            $manager->persist($invoice);

            // Écritures comptables pour les factures comptabilisées.
            if (InvoiceStatus::Posted === $targetStatus) {
                $businessId = (int) $business->getId();
                $seq = &$sequenceByBusiness[$businessId];
                $seq ??= 0;

                foreach ($this->buildEntries($invoice, $supplier, $businessId, $seq) as $entry) {
                    $manager->persist($entry);
                }
                unset($seq);
            }
        }

        $manager->flush();
    }

    /**
     * Fait évoluer une facture de "received" vers le statut cible en
     * respectant les transitions autorisées.
     */
    private function driveToStatus(Invoice $invoice, InvoiceStatus $target): void
    {
        $path = match ($target) {
            InvoiceStatus::Received => [],
            InvoiceStatus::ToValidate => [InvoiceStatus::ToValidate],
            InvoiceStatus::Validated => [InvoiceStatus::ToValidate, InvoiceStatus::Validated],
            InvoiceStatus::Posted => [InvoiceStatus::ToValidate, InvoiceStatus::Validated, InvoiceStatus::Posted],
            InvoiceStatus::Rejected => [InvoiceStatus::ToValidate, InvoiceStatus::Rejected],
        };

        foreach ($path as $step) {
            $invoice->changeStatus($step);
        }
    }

    /**
     * Construit les écritures comptables équilibrées d'une facture :
     * débit des comptes de charge (HT) + débit TVA déductible, crédit
     * fournisseur (TTC).
     *
     * @return list<AccountingEntry>
     */
    private function buildEntries(Invoice $invoice, Supplier $supplier, int $businessId, int &$seq): array
    {
        $entries = [];
        $date = $invoice->getDate();
        $piece = $invoice->getNumber();

        // Débit : un compte de charge par ligne (montant HT).
        foreach ($invoice->getLines() as $line) {
            $entries[] = new AccountingEntry(
                $invoice,
                $line->getComptePcgCharge(),
                'Achats',
                'ACH',
                'Achats',
                $line->getDescription(),
                $line->getLineHtCents(),
                true,
                $date,
                ++$seq,
                $piece,
                $businessId,
            );
        }

        // Débit : TVA déductible (total TVA).
        $entries[] = new AccountingEntry(
            $invoice,
            self::VAT_ACCOUNT,
            'TVA déductible',
            'ACH',
            'Achats',
            'TVA déductible',
            $invoice->getTotalVatCents(),
            true,
            $date,
            ++$seq,
            $piece,
            $businessId,
        );

        // Crédit : compte fournisseur (total TTC).
        $entries[] = new AccountingEntry(
            $invoice,
            $supplier->getComptePcg(),
            $supplier->getRaisonSociale(),
            'ACH',
            'Achats',
            'Facture '.$supplier->getRaisonSociale(),
            $invoice->getTotalTtcCents(),
            false,
            $date,
            ++$seq,
            $piece,
            $businessId,
        );

        return $entries;
    }

    /**
     * Complète une base de 13 chiffres avec la clé de Luhn pour produire un
     * SIRET valide vis-à-vis de la contrainte {@see \App\Validator\Siret}.
     */
    private function makeSiret(string $base13): string
    {
        for ($d = 0; $d <= 9; ++$d) {
            $candidate = $base13.$d;
            if (SiretValidator::isLuhnValid($candidate)) {
                return $candidate;
            }
        }

        throw new \LogicException('Impossible de calculer une clé SIRET valide.');
    }
}
