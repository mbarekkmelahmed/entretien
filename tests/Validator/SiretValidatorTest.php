<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Validator\Siret;
use App\Validator\SiretValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class SiretValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): SiretValidator
    {
        return new SiretValidator();
    }

    public function testValidSiretIsAccepted(): void
    {
        // SIRET réels valides (clé de Luhn correcte).
        $this->validator->validate('73228293200019', new Siret());

        $this->assertNoViolation();
    }

    public function testWrongLuhnKeyIsRejected(): void
    {
        // Même base mais clé de contrôle fausse.
        $this->validator->validate('73228293200018', new Siret());

        $this->buildViolation('Le numéro "{{ value }}" n\'est pas un SIRET valide.')
            ->setParameter('{{ value }}', '73228293200018')
            ->assertRaised();
    }

    public function testNonNumericOrWrongLengthIsRejected(): void
    {
        $this->validator->validate('123', new Siret());

        $this->buildViolation('Le numéro "{{ value }}" n\'est pas un SIRET valide.')
            ->setParameter('{{ value }}', '123')
            ->assertRaised();
    }

    public function testNullAndEmptyAreIgnored(): void
    {
        $this->validator->validate(null, new Siret());
        $this->validator->validate('', new Siret());

        $this->assertNoViolation();
    }

    public function testLuhnHelper(): void
    {
        self::assertTrue(SiretValidator::isLuhnValid('73228293200019'));
        self::assertFalse(SiretValidator::isLuhnValid('73228293200018'));
    }
}
