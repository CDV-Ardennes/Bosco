<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Domain\Model\User;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Id\UserId;
use App\Infrastructure\Validator\UniqueEmail;
use App\Infrastructure\Validator\ValidValueObject;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The email of a super admin to add, or of an existing user (ADR 0035). The id is not a form field: the controller
 * sets it, and UniqueEmail accepts the current email of this user.
 */
#[UniqueEmail(userIdField: 'userId')]
final class UserEmailData
{
    #[Assert\NotBlank]
    #[ValidValueObject(Email::class)]
    public ?string $email = null;

    public function __construct(public readonly ?UserId $userId = null)
    {
    }

    public static function fromUser(User $user): self
    {
        $data = new self($user->id);
        $data->email = $user->email->value;

        return $data;
    }
}
