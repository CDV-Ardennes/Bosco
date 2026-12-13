<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Storage;

use App\Domain\Service\PhotoStorage;
use App\Infrastructure\Storage\FlysystemPhotoStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The test environment uses the memory adapter of Flysystem.
 */
#[CoversClass(FlysystemPhotoStorage::class)]
final class FlysystemPhotoStorageTest extends KernelTestCase
{
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    private PhotoStorage $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->storage = self::getContainer()->get(PhotoStorage::class);
    }

    public function testItStoresReadsAndDeletesAPhoto(): void
    {
        $this->storage->store('association/equipment/sheet.png', self::stream(self::PNG));

        self::assertSame(self::PNG, stream_get_contents($this->storage->read('association/equipment/sheet.png')));
        self::assertSame('image/png', $this->storage->mimeType('association/equipment/sheet.png'));

        $this->storage->delete('association/equipment/sheet.png');

        $this->expectException(\RuntimeException::class);
        $this->storage->read('association/equipment/sheet.png');
    }

    public function testItDeletesADirectory(): void
    {
        $this->storage->store('association/equipment/unit/sheet.png', self::stream(self::PNG));
        $this->storage->store('association/other/sheet.png', self::stream(self::PNG));

        $this->storage->deleteDirectory('association/equipment');

        self::assertSame(self::PNG, stream_get_contents($this->storage->read('association/other/sheet.png')));
        $this->expectException(\RuntimeException::class);
        $this->storage->mimeType('association/equipment/unit/sheet.png');
    }

    /**
     * @return resource
     */
    private static function stream(string $contents): mixed
    {
        $stream = fopen('php://memory', 'r+') ?: throw new \RuntimeException('No memory stream.');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }
}
