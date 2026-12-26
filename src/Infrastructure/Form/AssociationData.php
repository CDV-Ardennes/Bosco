<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\Validator\AvailableSlug;
use App\Infrastructure\Validator\UniqueEmail;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new association and the email of its first admin (ADR 0035). An empty slug is generated from the name.
 */
#[UniqueEmail(field: 'adminEmail')]
final class AssociationData extends AssociationEditData
{
    #[ValidValueObject(Slug::class)]
    #[AvailableSlug]
    public ?string $slug = null;

    #[Assert\NotBlank]
    #[ValidValueObject(Email::class)]
    public ?string $adminEmail = null;
}
