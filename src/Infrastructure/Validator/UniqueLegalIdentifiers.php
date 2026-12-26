<?php
declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Checks that no other association of the platform has the RNA or the SIRET of an AssociationEditData (ADR 0003).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueLegalIdentifiers extends Constraint
{
    public const string NOT_UNIQUE_ERROR = '7a3e6c90-1f4b-4d85-9c2e-8b5d0f7a6e43';

    protected const array ERROR_NAMES = [
        self::NOT_UNIQUE_ERROR => 'NOT_UNIQUE_ERROR',
    ];

    public string $rnaMessage = 'Another association already has this RNA number.';
    public string $siretMessage = 'Another association already has this SIRET number.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
