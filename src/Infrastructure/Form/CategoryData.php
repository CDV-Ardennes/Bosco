<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\Category;
use App\Domain\Model\ProcessingMode;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\CategoryId;
use App\Infrastructure\Validator\UniqueCategoryName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the category form. The association and the category are not form fields:
 * the controller sets them, and UniqueCategoryName uses them.
 */
#[UniqueCategoryName]
final class CategoryData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: Category::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Choose a processing mode.')]
    public ?ProcessingMode $processingMode = null;

    public ?string $description = null;

    public function __construct(
        public readonly AssociationId $associationId,
        public readonly ?CategoryId $categoryId = null,
    ) {
    }

    public static function fromCategory(Category $category): self
    {
        $data = new self($category->association->id, $category->id);
        $data->name = $category->name;
        $data->processingMode = $category->processingMode;
        $data->description = $category->description;

        return $data;
    }
}
