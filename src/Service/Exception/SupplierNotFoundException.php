<?php

declare(strict_types=1);

namespace App\Service\Exception;

/**
 * Levée lorsqu'une facture référence un fournisseur (supplier_id) inexistant.
 * Traduite en réponse HTTP 404 par {@see \App\EventSubscriber\ApiExceptionSubscriber}.
 */
final class SupplierNotFoundException extends \RuntimeException
{
    public static function withId(int $id): self
    {
        return new self(sprintf('Aucun fournisseur trouvé pour l\'identifiant %d.', $id));
    }
}
