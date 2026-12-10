<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailAlreadyUsedException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte client à partir des données validées du formulaire d'inscription.
 */
final class UserRegistration
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws EmailAlreadyUsedException si l'e-mail est déjà pris (course entre deux inscriptions)
     */
    public function register(RegistrationData $data): User
    {
        $user = new User((string) $data->email, trim((string) $data->firstName), trim((string) $data->lastName));
        // Rôle imposé côté serveur : jamais issu de la saisie (ROLE_USER est ajouté par getRoles()).
        $user->setRoles([]);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Inscription concurrente avec le même e-mail : l'EntityManager est fermé, ne plus l'utiliser.
            throw new EmailAlreadyUsedException('Adresse e-mail déjà utilisée.', 0, $e);
        }

        return $user;
    }
}
