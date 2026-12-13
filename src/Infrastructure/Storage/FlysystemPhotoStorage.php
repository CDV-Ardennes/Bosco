<?php
declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Domain\Service\PhotoStorage;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Target;

#[AsAlias(PhotoStorage::class)]
final readonly class FlysystemPhotoStorage implements PhotoStorage
{
    public function __construct(
        #[Target('photo.storage')]
        private FilesystemOperator $storage,
    ) {
    }

    public function store(string $path, mixed $contents): void
    {
        $this->storage->writeStream($path, $contents);
    }

    public function read(string $path): mixed
    {
        try {
            return $this->storage->readStream($path);
        } catch (FilesystemException $e) {
            throw new \RuntimeException(\sprintf('The photo "%s" cannot be read.', $path), previous: $e);
        }
    }

    public function mimeType(string $path): string
    {
        try {
            return $this->storage->mimeType($path);
        } catch (FilesystemException $e) {
            throw new \RuntimeException(\sprintf('The photo "%s" cannot be read.', $path), previous: $e);
        }
    }

    public function delete(string $path): void
    {
        $this->storage->delete($path);
    }

    public function deleteDirectory(string $path): void
    {
        $this->storage->deleteDirectory($path);
    }
}
