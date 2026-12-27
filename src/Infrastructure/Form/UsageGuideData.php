<?php
declare(strict_types=1);

namespace App\Infrastructure\Form;

use App\Infrastructure\Validator\UsageGuide;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class UsageGuideData
{
    #[Assert\NotNull(message: 'Choose a PDF file.')]
    #[UsageGuide]
    public ?UploadedFile $file = null;
}
