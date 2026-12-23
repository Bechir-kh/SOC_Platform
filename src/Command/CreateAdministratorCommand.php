<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:administrator:create',
    description: 'Create the initial administrator account.',
)]
final class CreateAdministratorCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$input->isInteractive()) {
            $io->error('Run this command interactively so the administrator password is not exposed in command arguments.');

            return Command::FAILURE;
        }

        foreach ($this->users->findAll() as $user) {
            if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                $io->error('An administrator account already exists.');

                return Command::FAILURE;
            }
        }

        $email = mb_strtolower(trim((string) $io->ask('Administrator email')));
        $firstName = trim((string) $io->ask('Administrator first name'));
        $lastName = trim((string) $io->ask('Administrator last name'));
        $password = (string) $io->askHidden('Administrator password');
        $passwordConfirmation = (string) $io->askHidden('Confirm administrator password');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) {
            $io->error('Enter a valid email address of no more than 180 characters.');

            return Command::INVALID;
        }

        if ('' === $firstName || strlen($firstName) > 100 || '' === $lastName || strlen($lastName) > 100) {
            $io->error('First and last names must each contain between 1 and 100 characters.');

            return Command::INVALID;
        }

        if (strlen($password) < 12 || strlen($password) > 4096 || $password !== $passwordConfirmation) {
            $io->error('Passwords must match and contain between 12 and 4096 characters.');

            return Command::INVALID;
        }

        if (null !== $this->users->findOneBy(['email' => $email])) {
            $io->error('An account with that email already exists.');

            return Command::FAILURE;
        }

        $administrator = new User($email, '', $firstName, $lastName, ['ROLE_ADMIN']);
        $administrator->setPassword($this->passwordHasher->hashPassword($administrator, $password));
        $this->entityManager->persist($administrator);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            $io->error('An account with that email already exists.');

            return Command::FAILURE;
        }

        $io->success(sprintf('Administrator account created for %s.', $email));

        return Command::SUCCESS;
    }
}
