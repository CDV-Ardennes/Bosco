<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Doctrine;

use App\Domain\Model\Association;
use App\Domain\Model\User;
use App\Infrastructure\Doctrine\Type\AssociationIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MappingTest extends KernelTestCase
{
    /**
     * Every class of src/Infrastructure/Doctrine/Type with the #[AsDbalType] attribute.
     *
     * @return iterable<string, array{string, class-string<Type>}>
     */
    public static function types(): iterable
    {
        foreach (glob(__DIR__.'/../../../../src/Infrastructure/Doctrine/Type/*.php') ?: [] as $file) {
            $class = 'App\\Infrastructure\\Doctrine\\Type\\'.basename($file, '.php');
            \assert(class_exists($class));
            foreach (new \ReflectionClass($class)->getAttributes(AsDbalType::class) as $attribute) {
                \assert(is_subclass_of($class, Type::class));

                yield $class => [$attribute->newInstance()->name ?? $class, $class];
            }
        }
    }

    /**
     * @param class-string<Type> $class
     */
    #[DataProvider('types')]
    public function testCustomTypesAreRegistered(string $name, string $class): void
    {
        self::bootKernel();
        // Custom types live in the connection's TypeProvider, not the global Type registry
        $types = self::getContainer()->get(EntityManagerInterface::class)
            ->getConnection()
            ->getConfiguration()
            ->getTypeProvider();

        self::assertInstanceOf($class, $types->get($name));
    }

    public function testEntitiesAreMappedWithoutErrors(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $validator = new SchemaValidator($em);

        foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
            self::assertSame([], $validator->validateClass($metadata), $metadata->getName());
        }
    }

    public function testTheUserReferencesItsAssociationThroughATypedForeignKey(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $mapping = $em->getClassMetadata(User::class)->getAssociationMapping('association');

        self::assertSame(Association::class, $mapping->targetEntity);
        self::assertSame(AssociationIdType::NAME, $em->getClassMetadata(Association::class)->getTypeOfField('id'));
    }
}
