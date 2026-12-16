<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\QrCode;

use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\EquipmentUnit;
use App\Domain\Model\ProcessingMode;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Slug;
use App\Infrastructure\QrCode\QrCodeUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(QrCodeUrl::class)]
final class QrCodeUrlTest extends TestCase
{
    public function testTheUrlOfAUnitIsTheShortUrlOnTheShortHostInUppercase(): void
    {
        $unit = $this->unit();

        self::assertSame('HTTPS://B.EXAMPLE.FR/U/'.$unit->shortCode->value, $this->qrCodeUrl('b.example.fr')->ofUnit($unit));
    }

    public function testWithoutAShortHostTheUrlOfAUnitIsOnTheHostOfTheRequest(): void
    {
        $unit = $this->unit();

        self::assertSame('HTTPS://BOSCO.EXAMPLE.FR:8443/U/'.$unit->shortCode->value, $this->qrCodeUrl('')->ofUnit($unit));
    }

    public function testTheUrlOfAnEquipmentIsTheShortUrlOnTheShortHostInUppercase(): void
    {
        $equipment = $this->equipment();

        self::assertSame('HTTPS://B.EXAMPLE.FR/E/'.$equipment->shortCode->value, $this->qrCodeUrl('b.example.fr')->ofEquipment($equipment));
    }

    public function testWithoutAShortHostTheUrlOfAnEquipmentIsOnTheHostOfTheRequest(): void
    {
        $equipment = $this->equipment();

        self::assertSame('HTTPS://BOSCO.EXAMPLE.FR:8443/E/'.$equipment->shortCode->value, $this->qrCodeUrl('')->ofEquipment($equipment));
    }

    private function qrCodeUrl(string $shortUrlHost): QrCodeUrl
    {
        $routes = new RouteCollection();
        $routes->add('short_code_equipment', new Route('/E/{code}'));
        $routes->add('short_code_unit', new Route('/U/{code}'));

        return new QrCodeUrl(new UrlGenerator($routes, new RequestContext(host: 'bosco.example.fr', scheme: 'https', httpsPort: 8443)), $shortUrlHost);
    }

    private function equipment(): Equipment
    {
        return Equipment::individual($this->category(ProcessingMode::Individual), new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')), null, EquipmentState::InService);
    }

    private function unit(): EquipmentUnit
    {
        return Equipment::pooled($this->category(ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')))
            ->addUnit('M1', EquipmentState::InService);
    }

    private function category(ProcessingMode $processingMode): Category
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));

        return new Category(Association::register('Club de voile', $slugGenerator), 'Catégorie', $processingMode);
    }
}
