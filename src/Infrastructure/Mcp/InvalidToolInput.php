<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp;

/**
 * An argument of a tool that the JSON schema can't refuse, such as a photo that is not an image. Mapped to 422 in
 * api_platform.yaml, so the model reads the message and can fix its call.
 */
final class InvalidToolInput extends \InvalidArgumentException
{
}
