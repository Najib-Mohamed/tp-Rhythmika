<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\RegistrationData;
use App\Exception\EmailAlreadyUsedException;
use App\Service\UserRegistration;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserRegistrationTest extends TestCase
{
    public function testUneViolationDUniciteDevientUneExceptionMetier(): void
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('hash');
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException($this->createStub(UniqueConstraintViolationException::class));

        $donnees = new RegistrationData();
        $donnees->firstName = 'Camille';
        $donnees->lastName = 'Moreau';
        $donnees->email = 'camille@test.fr';
        $donnees->plainPassword = 'un-mot-de-passe-solide-2026';

        $this->expectException(EmailAlreadyUsedException::class);
        (new UserRegistration($hasher, $entityManager))->register($donnees);
    }
}
