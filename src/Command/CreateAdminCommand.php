<?php

declare(strict_types=1);

namespace App\Command;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Crée un compte administrateur (ROLE_ADMIN) ou promeut un compte existant.
 *
 * Le mot de passe n'est jamais accepté en option ni en argument (il finirait dans l'historique du shell
 * et la liste des processus) : saisie masquée avec confirmation uniquement. Il n'est jamais affiché ni journalisé.
 */
#[AsCommand(name: 'app:create-admin', description: 'Crée un administrateur (saisie masquée du mot de passe) ou promeut un compte existant (--promote).')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly LoggerInterface $adminLogger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Adresse e-mail de l\'administrateur (demandée si absente)')
            ->addOption('promote', null, InputOption::VALUE_NONE, 'Promeut un compte existant en administrateur, sans toucher à son mot de passe');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $input->getArgument('email');
        if (!\is_string($email) || '' === trim($email)) {
            if (!$input->isInteractive()) {
                $io->error('Adresse e-mail manquante.');

                return Command::FAILURE;
            }
            $email = (string) $io->ask('Adresse e-mail');
        }
        $email = mb_strtolower(trim($email));

        return $input->getOption('promote') ? $this->promote($io, $email) : $this->create($io, $input, $email);
    }

    private function promote(SymfonyStyle $io, string $email): int
    {
        $user = $this->users->findOneBy(['email' => $email]);
        if (!$user instanceof User) {
            $io->error('Aucun compte ne correspond à cette adresse e-mail.');

            return Command::FAILURE;
        }

        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $io->warning('Ce compte est déjà administrateur.');

            return Command::SUCCESS;
        }

        $user->setRoles([...$user->getRoles(), 'ROLE_ADMIN']);
        $this->entityManager->flush();
        $this->adminLogger->info('Compte promu administrateur en ligne de commande.', ['userId' => (string) $user->getId(), 'email' => $user->getEmail()]);
        $io->success('Compte promu administrateur.');

        return Command::SUCCESS;
    }

    private function create(SymfonyStyle $io, InputInterface $input, string $email): int
    {
        if (!$input->isInteractive()) {
            $io->error('La création d\'un administrateur exige une saisie interactive (le mot de passe ne peut pas être passé en option).');

            return Command::FAILURE;
        }

        $firstName = (string) $io->ask('Prénom');
        $lastName = (string) $io->ask('Nom');
        $password = $this->askHidden($io, 'Mot de passe (12 caractères minimum)');
        $confirmation = $this->askHidden($io, 'Confirmez le mot de passe');

        if ($password !== $confirmation) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        // Mêmes règles que l'inscription publique : longueur, e-mail, unicité, mot de passe compromis.
        $data = new RegistrationData();
        $data->firstName = $firstName;
        $data->lastName = $lastName;
        $data->email = $email;
        $data->plainPassword = $password;

        $violations = $this->validator->validate($data);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error((string) $violation->getMessage());
            }

            return Command::FAILURE;
        }

        $user = new User((string) $data->email, trim($firstName), trim($lastName));
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $io->error('Cette adresse e-mail est déjà utilisée.');

            return Command::FAILURE;
        }

        $this->adminLogger->info('Administrateur créé en ligne de commande.', ['userId' => (string) $user->getId(), 'email' => $user->getEmail()]);
        $io->success(\sprintf('Administrateur créé : %s', $user->getEmail()));

        return Command::SUCCESS;
    }

    private function askHidden(SymfonyStyle $io, string $label): string
    {
        $question = new Question($label);
        $question->setHidden(true);
        // Pas de repli en saisie visible : si la saisie ne peut pas être masquée, la commande échoue.
        $question->setHiddenFallback(false);

        return (string) $io->askQuestion($question);
    }
}
