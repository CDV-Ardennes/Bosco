<?php
declare(strict_types=1);

namespace App\Application\Association;

use App\Application\Member\SendWelcomeEmail;
use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Model\Role;
use App\Domain\Model\User;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Repository\UserRepository;
use App\Domain\Service\SlugGenerator;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Domain\ValueObject\Slug;

/**
 * Creates an association with its first admin, in one transaction, then sends the welcome email to the admin (ADR
 * 0035). The form checks that the slug, the RNA, the SIRET and the email are free (ADR 0009).
 */
final readonly class RegisterAssociation
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private UserRepository $userRepository,
        private SlugGenerator $slugGenerator,
        private TransactionRunner $transactionRunner,
        private SendWelcomeEmail $sendWelcomeEmail,
    ) {
    }

    /**
     * @param Slug|null $slug null to generate it from the name
     *
     * @throws AssociationException when the name is empty
     */
    public function __invoke(string $name, Email $adminEmail, ?Slug $slug = null, ?Rna $rna = null, ?Siret $siret = null): Association
    {
        $association = Association::register($name, $this->slugGenerator, $rna, $siret, $slug);
        $admin = User::forAssociation($association, $adminEmail, role: Role::AssociationAdmin);

        $this->transactionRunner->run(function () use ($association, $admin): void {
            $this->associationRepository->save($association);
            $this->userRepository->save($admin);
        });
        ($this->sendWelcomeEmail)($admin);

        return $association;
    }
}
