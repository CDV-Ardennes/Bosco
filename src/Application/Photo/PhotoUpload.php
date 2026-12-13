<?php
declare(strict_types=1);

namespace App\Application\Photo;

/**
 * A photo sent with an inventory sheet or a defect report, without a dependency on HttpFoundation.
 */
final readonly class PhotoUpload
{
    /**
     * @param resource $contents
     * @param string   $extension of the file, such as "jpg"
     */
    public function __construct(
        public mixed $contents,
        public string $extension,
    ) {
    }
}
