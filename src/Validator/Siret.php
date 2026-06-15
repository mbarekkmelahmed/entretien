<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Contrainte de validation d'un numéro SIRET :
 * 14 chiffres dont la clé de contrôle satisfait l'algorithme de Luhn.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Siret extends Constraint
{
    public string $message = 'Le numéro "{{ value }}" n\'est pas un SIRET valide.';
}
