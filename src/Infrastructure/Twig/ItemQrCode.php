<?php
declare(strict_types=1);

namespace App\Infrastructure\Twig;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Infrastructure\QrCode\QrCodeUrl;
use Endroid\QrCode\Builder\BuilderInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The QR code of an equipment or of a unit as an SVG data URI, with the logo (ADR 0018). The PDF documents embed it,
 * because Gotenberg can't call the application (ADR 0032).
 */
final readonly class ItemQrCode
{
    public function __construct(
        private BuilderInterface $svgQrCodeBuilder,
        private QrCodeUrl $qrCodeUrl,
    ) {
    }

    #[AsTwigFunction('item_qr_code')]
    public function dataUri(Equipment $equipment, ?EquipmentUnit $unit = null): string
    {
        $url = null === $unit ? $this->qrCodeUrl->ofEquipment($equipment) : $this->qrCodeUrl->ofUnit($unit);

        return $this->svgQrCodeBuilder->build(data: $url)->getDataUri();
    }
}
