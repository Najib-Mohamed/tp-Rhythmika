<?php

declare(strict_types=1);

namespace App\Tests\Integration\Dto;

use App\Dto\RegistrationData;
use App\Factory\UserFactory;
use App\Tests\Integration\IntegrationTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationDataUniqueTest extends IntegrationTestCase
{
    private function donnees(string $email): RegistrationData
    {
        $donnees = new RegistrationData();
        $donnees->firstName = 'Camille';
        $donnees->lastName = 'Durand';
        $donnees->email = $email;
        $donnees->plainPassword = 'un-mot-de-passe-solide-2026';

        return $donnees;
    }

    /**
     * @return list<string> messages des violations portant sur l'email
     */
    private function erreursEmail(RegistrationData $donnees): array
    {
        $violations = static::getContainer()->get(ValidatorInterface::class)->validate($donnees);
        $messages = [];
        foreach ($violations as $violation) {
            if ('email' === $violation->getPropertyPath()) {
                $messages[] = (string) $violation->getMessage();
            }
        }

        return $messages;
    }

    public function testUnEmailDejaPrisAvecUneCasseDifferenteEstRefuse(): void
    {
        UserFactory::createOne(['email' => 'foo@bar.com']);

        $erreurs = $this->erreursEmail($this->donnees('FOO@Bar.COM'));

        self::assertSame(['Cette adresse e-mail est déjà utilisée.'], $erreurs, 'Les casses différentes désignent le même compte.');
    }

    public function testUnEmailDejaPrisAvecDesEspacesEstRefuse(): void
    {
        UserFactory::createOne(['email' => 'foo@bar.com']);

        self::assertSame(['Cette adresse e-mail est déjà utilisée.'], $this->erreursEmail($this->donnees('  foo@bar.com ')));
    }

    public function testUnEmailInconnuEstAccepte(): void
    {
        UserFactory::createOne(['email' => 'foo@bar.com']);

        self::assertSame([], $this->erreursEmail($this->donnees('autre@bar.com')));
    }
}
