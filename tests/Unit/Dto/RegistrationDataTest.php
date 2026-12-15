<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto;

use App\Dto\RegistrationData;
use PHPUnit\Framework\TestCase;

final class RegistrationDataTest extends TestCase
{
    public function testLEmailEstNettoyeEtMisEnMinuscules(): void
    {
        $donnees = new RegistrationData();
        $donnees->email = '  Foo@Bar.COM ';

        self::assertSame('foo@bar.com', $donnees->email, 'Espaces retirés et casse normalisée.');
    }

    public function testLEmailNulResteNul(): void
    {
        $donnees = new RegistrationData();
        $donnees->email = 'a@b.fr';
        $donnees->email = null;

        self::assertNull($donnees->email);
    }

    public function testLesCaracteresAccentuesSontMisEnMinuscules(): void
    {
        $donnees = new RegistrationData();
        $donnees->email = 'ÉLODIE@Exemple.FR';

        self::assertSame('élodie@exemple.fr', $donnees->email, 'mb_strtolower gère le multi-octet.');
    }
}
