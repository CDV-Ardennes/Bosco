<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Photo;

use App\Application\Photo\PhotoUpload;
use App\Infrastructure\Mcp\InvalidToolInput;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Decodes a photo that an MCP tool receives in base64, and checks it with the rules of the upload forms: JPEG, PNG,
 * WebP or HEIC, up to 10 MB (ADR 0014, ADR 0021).
 */
final readonly class Base64Photo
{
    public const string MAX_SIZE = '10M';
    public const array MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic'];

    private const int MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(private ValidatorInterface $validator)
    {
    }

    /**
     * @param string $base64 the bytes of the photo in base64, with or without a "data:image/...;base64," prefix
     *
     * @throws InvalidToolInput when the value is not base64, or not an accepted photo
     */
    public function decode(string $base64): PhotoUpload
    {
        $base64 = preg_replace('/^data:[^,]*;base64,/', '', trim($base64)) ?? '';
        // Each 4 characters of base64 hold 3 bytes: this refuses a photo that is too large before decoding it.
        if (\strlen($base64) > (int) ceil(self::MAX_BYTES / 3) * 4 + 4) {
            throw new InvalidToolInput('The photo is larger than 10 MB.');
        }
        $bytes = base64_decode(preg_replace('/\s+/', '', $base64) ?? '', true);
        if (false === $bytes || '' === $bytes) {
            throw new InvalidToolInput('The photo is not valid base64.');
        }

        $path = tempnam(sys_get_temp_dir(), 'mcp-photo-') ?: throw new \RuntimeException('Cannot create a temporary file for the photo.');
        try {
            file_put_contents($path, $bytes);
            $file = new File($path);
            $violations = $this->validator->validate($file, new Image(
                maxSize: self::MAX_SIZE,
                mimeTypes: self::MIME_TYPES,
                mimeTypesMessage: 'Send a JPEG, PNG, WebP or HEIC photo.',
            ));
            if (\count($violations) > 0) {
                throw new InvalidToolInput(\sprintf('The photo is refused: %s', $violations->get(0)->getMessage()));
            }
            $extension = $file->guessExtension() ?? throw new InvalidToolInput('The type of the photo is unknown.');
        } finally {
            unlink($path);
        }

        $contents = fopen('php://temp', 'w+') ?: throw new \RuntimeException('Cannot open a stream for the photo.');
        fwrite($contents, $bytes);
        rewind($contents);

        return new PhotoUpload($contents, $extension);
    }
}
