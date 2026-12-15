<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CreateAdminCommandTest extends IntegrationTestCase
{
    private const MOT_DE_PASSE = 'un-mot-de-passe-solide-2026';

    private function testeur(): CommandTester
    {
        return new CommandTester(new Application(self::$kernel)->find('app:create-admin'));
    }

    private function utilisateur(string $email): ?User
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        return static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testCreeUnAdministrateurAvecMotDePasseHache(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs(['Ada', 'Lovelace', self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        $code = $testeur->execute(['email' => 'Admin@Boutique.test']);

        self::assertSame(Command::SUCCESS, $code, $testeur->getDisplay());
        $user = $this->utilisateur('admin@boutique.test');
        self::assertInstanceOf(User::class, $user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertNotSame(self::MOT_DE_PASSE, $user->getPassword());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::MOT_DE_PASSE));
        self::assertStringNotContainsString(self::MOT_DE_PASSE, $testeur->getDisplay(), 'Le mot de passe ne doit jamais être affiché.');
    }

    public function testRefuseUnEmailDejaUtilise(): void
    {
        UserFactory::createOne(['email' => 'doublon@boutique.test']);
        $testeur = $this->testeur();
        $testeur->setInputs(['Ada', 'Lovelace', self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        $code = $testeur->execute(['email' => 'doublon@boutique.test']);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('déjà utilisée', $testeur->getDisplay());
        self::assertNotContains('ROLE_ADMIN', $this->utilisateur('doublon@boutique.test')->getRoles());
    }

    public function testRefuseDesMotsDePasseDifferents(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs(['Ada', 'Lovelace', self::MOT_DE_PASSE, 'autre-mot-de-passe-2026']);

        $code = $testeur->execute(['email' => 'nouveau@boutique.test']);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('ne correspondent pas', $testeur->getDisplay());
        self::assertNull($this->utilisateur('nouveau@boutique.test'));
    }

    public function testRefuseUnMotDePasseFaible(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs(['Ada', 'Lovelace', 'court', 'court']);

        $code = $testeur->execute(['email' => 'faible@boutique.test']);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('au moins 12 caractères', $testeur->getDisplay());
        self::assertNull($this->utilisateur('faible@boutique.test'));
    }

    public function testRefuseUnEmailInvalide(): void
    {
        $testeur = $this->testeur();
        $testeur->setInputs(['Ada', 'Lovelace', self::MOT_DE_PASSE, self::MOT_DE_PASSE]);

        self::assertSame(Command::FAILURE, $testeur->execute(['email' => 'pas-un-email']));
    }

    public function testPromeutUnCompteExistantSansToucherAuMotDePasse(): void
    {
        UserFactory::createOne(['email' => 'client@boutique.test', 'plainPassword' => 'ancien-mot-de-passe-2026']);
        $avant = $this->utilisateur('client@boutique.test')->getPassword();
        $testeur = $this->testeur();

        $code = $testeur->execute(['email' => 'client@boutique.test', '--promote' => true]);

        self::assertSame(Command::SUCCESS, $code, $testeur->getDisplay());
        $user = $this->utilisateur('client@boutique.test');
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertSame($avant, $user->getPassword());
    }

    public function testPromoteRefuseUnCompteInconnu(): void
    {
        $testeur = $this->testeur();

        self::assertSame(Command::FAILURE, $testeur->execute(['email' => 'inconnu@boutique.test', '--promote' => true]));
    }

    public function testNAcceptePasLOptionPassword(): void
    {
        $this->expectException(\Symfony\Component\Console\Exception\InvalidOptionException::class);

        $this->testeur()->execute(['email' => 'x@boutique.test', '--password' => 'secret']);
    }

    public function testRefuseLaCreationSansInteraction(): void
    {
        $testeur = $this->testeur();

        $code = $testeur->execute(['email' => 'auto@boutique.test'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $code);
        self::assertNull($this->utilisateur('auto@boutique.test'));
    }
}
