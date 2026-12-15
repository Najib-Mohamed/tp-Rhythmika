<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données saisies dans le formulaire d'inscription.
 *
 * Classe mutable (et non `readonly`) : le composant Form hydrate l'objet propriété par propriété
 * après soumission, ce qu'une `readonly class` interdit. Aucun rôle n'est saisissable ici.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Cette adresse e-mail est déjà utilisée.')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'L\'adresse e-mail est obligatoire.')]
    #[Assert\Email(message: 'L\'adresse e-mail « {{ value }} » n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: 'L\'adresse e-mail ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null {
        // Normalisation (espaces et casse) dès l'hydratation : validation et unicité portent sur la valeur normalisée.
        set => null === $value ? null : mb_strtolower(trim($value));
    }

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le mot de passe est trop long.')]
    #[Assert\NotCompromisedPassword(message: 'Ce mot de passe a été compromis dans une fuite de données : choisissez-en un autre.', skipOnError: true)]
    public ?string $plainPassword = null;
}
