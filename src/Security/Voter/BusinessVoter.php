<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Business;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Isolation des données par cabinet.
 *
 * Règle unique : un utilisateur ne peut accéder qu'aux entreprises (Business)
 * rattachées à son propre cabinet. Un utilisateur du cabinet A ne peut donc
 * jamais consulter ni modifier les données du cabinet B.
 *
 * @extends Voter<self::ACCESS, Business>
 */
final class BusinessVoter extends Voter
{
    /** Attribut unique : accès (lecture ou écriture) à une entreprise. */
    public const ACCESS = 'BUSINESS_ACCESS';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCESS === $attribute && $subject instanceof Business;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        \assert($subject instanceof Business);

        // Comparaison par cabinet : même cabinet => accès autorisé.
        return $subject->getCabinet()->getId() === $user->getCabinet()->getId();
    }
}
