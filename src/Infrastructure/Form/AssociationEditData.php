<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Association;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use App\Infrastructure\Validator\UniqueLegalIdentifiers;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The fields of an association that a super admin edits (ADR 0035). The id is not a form field: the controller sets
 * it, and UniqueLegalIdentifiers uses it.
 */
#[UniqueLegalIdentifiers]
class AssociationEditData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: Association::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[ValidValueObject(Rna::class)]
    public ?string $rna = null;

    #[ValidValueObject(Siret::class)]
    public ?string $siret = null;

    public function __construct(public readonly ?AssociationId $associationId = null)
    {
    }

    public static function fromAssociation(Association $association): self
    {
        $data = new self($association->id);
        $data->name = $association->name;
        $data->rna = $association->rna?->value;
        $data->siret = $association->siret?->value;

        return $data;
    }

    // Not named rna(): the form would read the field through this method instead of the property.
    public function toRna(): ?Rna
    {
        return null === $this->rna ? null : new Rna($this->rna);
    }

    public function toSiret(): ?Siret
    {
        return null === $this->siret ? null : new Siret($this->siret);
    }
}
