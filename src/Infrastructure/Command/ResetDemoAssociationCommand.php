<?php
declare(strict_types=1);

namespace App\Infrastructure\Command;

use App\Application\Demo\ResetDemoAssociation;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\User;
use App\Infrastructure\Demo\DemoAssociation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Resets the demo association set in DEMO_ASSOCIATION (ADR 0032). A CronJob of the Helm chart runs it every night.
 */
#[AsCommand('app:demo:reset', 'Delete every row of the demo association, then create its demo data again')]
final readonly class ResetDemoAssociationCommand
{
    public function __construct(
        private DemoAssociation $demoAssociation,
        private ResetDemoAssociation $resetDemoAssociation,
        private PasswordHasherFactoryInterface $hashers,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Create the demo association when no association has the slug of DEMO_ASSOCIATION')]
        bool $create = false,
    ): int {
        if (!$this->demoAssociation->isEnabled()) {
            $io->error('DEMO_ASSOCIATION is empty: the demo is off.');

            return Command::FAILURE;
        }

        $slug = $this->demoAssociation->slug();
        // Nobody logs in to the demo with the login form: every visitor goes through /demo.
        $password = $this->hashers->getPasswordHasher(User::class)->hash(bin2hex(random_bytes(32)));

        try {
            ($this->resetDemoAssociation)($slug, $password, $create);
        } catch (AssociationException) {
            $io->error(\sprintf('No association has the slug "%s". Run the command with --create to create it.', $slug->value));

            return Command::FAILURE;
        } catch (\UnexpectedValueException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The demo association "%s" is reset.', $slug->value));

        return Command::SUCCESS;
    }
}
