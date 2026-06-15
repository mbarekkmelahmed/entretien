<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Business;
use App\Entity\Cabinet;
use App\Entity\User;
use App\Security\Voter\BusinessVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class BusinessVoterTest extends TestCase
{
    public function testGrantsAccessWithinSameCabinet(): void
    {
        $cabinet = $this->cabinet(1, 'Cabinet Alpha');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $user = new User('alice@cabinet-alpha.fr', $cabinet);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->vote($user, $business),
        );
    }

    public function testDeniesAccessAcrossCabinets(): void
    {
        $cabinetA = $this->cabinet(1, 'Cabinet Alpha');
        $cabinetB = $this->cabinet(2, 'Cabinet Beta');

        // L'entreprise appartient au cabinet B ; l'utilisateur au cabinet A.
        $business = new Business('Leroy Industries', '380129866', $cabinetB);
        $user = new User('alice@cabinet-alpha.fr', $cabinetA);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote($user, $business),
        );
    }

    public function testAbstainsOnUnsupportedAttribute(): void
    {
        $cabinet = $this->cabinet(1, 'Cabinet Alpha');
        $business = new Business('Dupont SARL', '732829320', $cabinet);
        $user = new User('alice@cabinet-alpha.fr', $cabinet);

        $token = $this->tokenFor($user);

        self::assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            (new BusinessVoter())->vote($token, $business, ['SOME_OTHER_ATTRIBUTE']),
        );
    }

    public function testDeniesWhenNotAuthenticated(): void
    {
        $cabinet = $this->cabinet(1, 'Cabinet Alpha');
        $business = new Business('Dupont SARL', '732829320', $cabinet);

        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            (new BusinessVoter())->vote($token, $business, [BusinessVoter::ACCESS]),
        );
    }

    private function vote(User $user, Business $business): int
    {
        return (new BusinessVoter())->vote($this->tokenFor($user), $business, [BusinessVoter::ACCESS]);
    }

    private function tokenFor(User $user): TokenInterface
    {
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    /**
     * Affecte un identifiant au cabinet (normalement géré par Doctrine) afin que
     * la comparaison du voter porte sur des entités distinctes mais identifiées.
     */
    private function cabinet(int $id, string $name): Cabinet
    {
        $cabinet = new Cabinet($name);
        $ref = new \ReflectionProperty(Cabinet::class, 'id');
        $ref->setValue($cabinet, $id);

        return $cabinet;
    }
}
