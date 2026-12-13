<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\DefectReport;
use App\Domain\Model\EquipmentUnit;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Reporter;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the public defect report form (ADR 0017). The unit is a field for a pooled equipment when the URL doesn't
 * name one; otherwise the controller sets it.
 */
final class DefectReportData
{
    public ?EquipmentUnit $unit = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: DefectReport::TITLE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $title = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    public ?string $description = null;

    #[Assert\Image(
        maxSize: '10M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/heic'],
        mimeTypesMessage: 'Send a JPEG, PNG, WebP or HEIC photo.',
    )]
    public ?UploadedFile $photo = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: Reporter::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $firstName = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: Reporter::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[ValidValueObject(Email::class)]
    public ?string $email = null;

    #[Assert\Length(max: Reporter::PHONE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $phone = null;

    /**
     * Builds the reporter from valid data.
     */
    public function reporter(): Reporter
    {
        \assert(null !== $this->firstName && null !== $this->lastName && null !== $this->email);

        return new Reporter($this->firstName, $this->lastName, new Email($this->email), $this->phone);
    }
}
