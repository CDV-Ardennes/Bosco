<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\ContactSubject;
use App\Domain\ValueObject\ContactMessage;
use App\Domain\ValueObject\Email;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of the contact form (ADR 0031). The hCaptcha field is not mapped.
 */
final class ContactData
{
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: ContactMessage::NAME_MAX_LENGTH, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\NotBlank]
    #[ValidValueObject(Email::class)]
    public ?string $email = null;

    #[Assert\NotNull(message: 'Choose a subject.')]
    public ?ContactSubject $subject = null;

    #[Assert\Length(max: ContactMessage::ASSOCIATION_MAX_LENGTH, normalizer: 'trim')]
    public ?string $association = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: ContactMessage::MESSAGE_MAX_LENGTH, normalizer: 'trim')]
    public ?string $message = null;
}
