<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Validator;

use App\Domain\Repository\StorageLocationRepository;
use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\StorageLocationId;
use App\Infrastructure\Form\StorageLocationData;
use App\Infrastructure\Validator\UniqueStorageLocationName;
use App\Infrastructure\Validator\UniqueStorageLocationNameValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<UniqueStorageLocationNameValidator>
 */
#[CoversClass(UniqueStorageLocationName::class)]
#[CoversClass(UniqueStorageLocationNameValidator::class)]
final class UniqueStorageLocationNameValidatorTest extends ConstraintValidatorTestCase
{
    private StorageLocationRepository $storageLocationRepository;

    protected function setUp(): void
    {
        $this->storageLocationRepository = self::createStub(StorageLocationRepository::class);

        parent::setUp();
    }

    protected function createValidator(): UniqueStorageLocationNameValidator
    {
        return new UniqueStorageLocationNameValidator($this->storageLocationRepository);
    }

    public function testItReportsANameThatAnotherLocationHas(): void
    {
        $this->storageLocationRepository = self::createStub(StorageLocationRepository::class);
        $this->storageLocationRepository->method('nameExists')->willReturn(true);
        $this->validator = $this->createValidator();

        $this->validate($this->data('Bateaux'), new UniqueStorageLocationName());

        $this->buildViolation('A storage location of the association already has this name.')
            ->atPath('property.path.name')
            ->setInvalidValue('Bateaux')
            ->setCode(UniqueStorageLocationName::NOT_UNIQUE_ERROR)
            ->assertRaised();
    }

    public function testItAcceptsANameThatNoOtherLocationHas(): void
    {
        $this->storageLocationRepository = self::createStub(StorageLocationRepository::class);
        $this->storageLocationRepository->method('nameExists')->willReturn(false);
        $this->validator = $this->createValidator();

        $this->validate($this->data('Gilets'), new UniqueStorageLocationName());

        $this->assertNoViolation();
    }

    public function testItLeavesOutTheEditedLocation(): void
    {
        $associationId = AssociationId::create();
        $storageLocationId = StorageLocationId::create();
        $storageLocationRepository = $this->createMock(StorageLocationRepository::class);
        $storageLocationRepository->expects($this->once())
            ->method('nameExists')
            ->with($associationId, 'Bateaux', $storageLocationId)
            ->willReturn(false);
        $this->storageLocationRepository = $storageLocationRepository;
        $this->validator = $this->createValidator();

        $this->validate($this->data('Bateaux', new StorageLocationData($associationId, $storageLocationId)), new UniqueStorageLocationName());

        $this->assertNoViolation();
    }

    #[TestWith([null])]
    #[TestWith(['  '])]
    public function testItIgnoresAnEmptyName(?string $name): void
    {
        $storageLocationRepository = $this->createMock(StorageLocationRepository::class);
        $storageLocationRepository->expects($this->never())->method('nameExists');
        $this->storageLocationRepository = $storageLocationRepository;
        $this->validator = $this->createValidator();

        $this->validate($this->data($name), new UniqueStorageLocationName());

        $this->assertNoViolation();
    }

    public function testItRejectsAnotherValue(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validate('Bateaux', new UniqueStorageLocationName());
    }

    private function data(?string $name, ?StorageLocationData $data = null): StorageLocationData
    {
        $data ??= new StorageLocationData(AssociationId::create());
        $data->name = $name;

        return $data;
    }
}
