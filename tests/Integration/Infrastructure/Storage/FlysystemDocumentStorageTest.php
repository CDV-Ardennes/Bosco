<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Storage;

use App\Domain\Service\DocumentStorage;
use App\Domain\Service\PhotoStorage;
use App\Infrastructure\Storage\FlysystemDocumentStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The test environment uses the memory adapter of Flysystem.
 */
#[CoversClass(FlysystemDocumentStorage::class)]
final class FlysystemDocumentStorageTest extends KernelTestCase
{
    private DocumentStorage $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->storage = self::getContainer()->get(DocumentStorage::class);
    }

    public function testItStoresReadsAndDeletesADocument(): void
    {
        $this->storage->store('association/equipment/guide.pdf', '%PDF');

        self::assertSame('%PDF', stream_get_contents($this->storage->read('association/equipment/guide.pdf')));

        $this->storage->delete('association/equipment/guide.pdf');

        $this->expectException(\RuntimeException::class);
        $this->storage->read('association/equipment/guide.pdf');
    }

    public function testItDeletesADirectoryAndLeavesThePhotos(): void
    {
        $photoStorage = self::getContainer()->get(PhotoStorage::class);
        $photoStorage->store('association/equipment/sheet.png', 'png');
        $this->storage->store('association/equipment/guide.pdf', '%PDF');
        $this->storage->store('association/other/guide.pdf', '%PDF');

        $this->storage->deleteDirectory('association/equipment');

        self::assertSame('%PDF', stream_get_contents($this->storage->read('association/other/guide.pdf')));
        self::assertSame('png', stream_get_contents($photoStorage->read('association/equipment/sheet.png')));
        $this->expectException(\RuntimeException::class);
        $this->storage->read('association/equipment/guide.pdf');
    }
}
