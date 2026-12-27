<?php
declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Domain\Service\DocumentStorage;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Target;

#[AsAlias(DocumentStorage::class)]
final readonly class FlysystemDocumentStorage implements DocumentStorage
{
    public function __construct(
        #[Target('document.storage')]
        private FilesystemOperator $storage,
    ) {
    }

    public function store(string $path, string $contents): void
    {
        $this->storage->write($path, $contents);
    }

    public function read(string $path): mixed
    {
        try {
            return $this->storage->readStream($path);
        } catch (FilesystemException $e) {
            throw new \RuntimeException(\sprintf('The document "%s" cannot be read.', $path), previous: $e);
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
