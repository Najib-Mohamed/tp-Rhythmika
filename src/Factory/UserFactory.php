<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'roles' => [],
            'plainPassword' => 'password',
        ];
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): User {
            $user = new User((string) $attributes['email'], (string) $attributes['firstName'], (string) $attributes['lastName']);
            $user->setRoles($attributes['roles']);
            $user->setPassword($this->passwordHasher->hashPassword($user, (string) $attributes['plainPassword']));

            return $user;
        });
    }
}
