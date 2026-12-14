<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Mcp\Photo;

use App\Infrastructure\Mcp\InvalidToolInput;
use App\Infrastructure\Mcp\Photo\Base64Photo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(Base64Photo::class)]
final class Base64PhotoTest extends TestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    public function testItDecodesAPhoto(): void
    {
        $photo = self::base64Photo()->decode(base64_encode(self::PNG));

        self::assertSame('png', $photo->extension);
        self::assertSame(self::PNG, stream_get_contents($photo->contents));
    }

    public function testItAcceptsADataUrl(): void
    {
        $photo = self::base64Photo()->decode('data:image/png;base64,'.base64_encode(self::PNG));

        self::assertSame('png', $photo->extension);
    }

    public function testItRefusesAValueThatIsNotBase64(): void
    {
        $this->expectExceptionObject(new InvalidToolInput('The photo is not valid base64.'));

        self::base64Photo()->decode('not base64!');
    }

    public function testItRefusesAFileThatIsNotAnImage(): void
    {
        $this->expectException(InvalidToolInput::class);

        self::base64Photo()->decode(base64_encode('%PDF-1.4 not an image'));
    }

    public function testItRefusesAPhotoLargerThan10Megabytes(): void
    {
        $this->expectExceptionObject(new InvalidToolInput('The photo is larger than 10 MB.'));

        self::base64Photo()->decode(str_repeat('A', 14 * 1024 * 1024));
    }

    private static function base64Photo(): Base64Photo
    {
        return new Base64Photo(Validation::createValidator());
    }
}
