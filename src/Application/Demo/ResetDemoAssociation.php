<?php
declare(strict_types=1);

namespace App\Application\Demo;

use App\Domain\Exception\AssociationException;
use App\Domain\Model\Association;
use App\Domain\Repository\AssociationRepository;
use App\Domain\Service\PhotoStorage;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Slug;

/**
 * Deletes the demo association with every row of it, then creates it again with its initial data (ADR 0032). The
 * deletion and the creation run in one transaction. The photos of the old association are deleted after the commit:
 * the new association has a new id, so its photos are in another directory.
 */
final readonly class ResetDemoAssociation
{
    public function __construct(
        private AssociationRepository $associationRepository,
        private CreateSkiClub $createSkiClub,
        private TransactionRunner $transactionRunner,
        private PhotoStorage $photoStorage,
    ) {
    }

    /**
     * @param string $hashedPassword the password of the users of the new association, already hashed
     * @param bool   $create         whether to create the association when no association has the slug
     *
     * @throws AssociationException      when no association has the slug, and $create is false
     * @throws \UnexpectedValueException when the new association gets another slug: nothing changes
     */
    public function __invoke(Slug $slug, string $hashedPassword, bool $create = false): Association
    {
        $oldId = null;
        $association = $this->transactionRunner->run(function () use ($slug, $hashedPassword, $create, &$oldId): Association {
            try {
                $old = $this->associationRepository->getBySlug($slug);
                $oldId = $old->id;
                $this->associationRepository->remove($old);
            } catch (AssociationException $exception) {
                if (!$create) {
                    throw $exception;
                }
            }

            $association = ($this->createSkiClub)($hashedPassword);
            if ($association->slug->value !== $slug->value) {
                throw new \UnexpectedValueException(\sprintf('The demo association gets the slug "%s", not "%s".', $association->slug->value, $slug->value));
            }

            return $association;
        });

        if ($oldId instanceof AssociationId) {
            $this->photoStorage->deleteDirectory((string) $oldId);
        }

        return $association;
    }
}
