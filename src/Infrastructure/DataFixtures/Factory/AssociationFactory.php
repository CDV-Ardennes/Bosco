<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Domain\Model\Association;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Host;
use App\Domain\ValueObject\Rna;
use App\Domain\ValueObject\Siret;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Association>
 */
final class AssociationFactory extends PersistentObjectFactory
{
    public function __construct(private readonly SlugGenerator $slugGenerator)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Association::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->company(),
            'rna' => null,
            'siret' => null,
            'host' => null,
            'chatTokenQuota' => 0,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(function (array $attributes): Association {
            \assert(\is_string($attributes['name']));
            \assert(null === $attributes['rna'] || $attributes['rna'] instanceof Rna);
            \assert(null === $attributes['siret'] || $attributes['siret'] instanceof Siret);
            \assert(null === $attributes['host'] || $attributes['host'] instanceof Host);
            \assert(\is_int($attributes['chatTokenQuota']));

            $association = Association::register(
                $attributes['name'],
                $this->slugGenerator,
                $attributes['rna'],
                $attributes['siret'],
                $attributes['host'],
            );
            $association->changeChatTokenQuota($attributes['chatTokenQuota']);

            return $association;
        });
    }
}
