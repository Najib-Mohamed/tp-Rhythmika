<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class UserTest extends TestCase
{
    public function testRoleUserToujoursPresent(): void
    {
        $utilisateur = Fabrique::utilisateur();
        self::assertSame(['ROLE_USER'], $utilisateur->getRoles());

        $utilisateur->setRoles(['ROLE_ADMIN']);
        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $utilisateur->getRoles());

        $utilisateur->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        self::assertCount(2, $utilisateur->getRoles(), 'ROLE_USER ne doit pas être dupliqué.');
    }

    public function testEmailNormaliseEnMinusculesEtSansEspaces(): void
    {
        $utilisateur = Fabrique::utilisateur('  Client@Rhythmika.TEST ');

        self::assertSame('client@rhythmika.test', $utilisateur->getEmail());
        self::assertSame('client@rhythmika.test', $utilisateur->getUserIdentifier());

        $utilisateur->setEmail('AUTRE@Exemple.FR');
        self::assertSame('autre@exemple.fr', $utilisateur->getEmail());
    }

    public function testLIdentifiantEstUnUuidV7DesLaConstruction(): void
    {
        self::assertInstanceOf(UuidV7::class, Fabrique::utilisateur()->getId());
    }
}
