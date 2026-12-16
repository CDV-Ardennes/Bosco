<?php
declare(strict_types=1);

namespace App\Infrastructure\QrCode;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use App\Domain\ValueObject\ShortCode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URL that the QR code of an equipment or of a unit holds (ADR 0029): its short URL, on the short host when there is
 * one, else on the host of the request.
 *
 * The URL is in uppercase, so that the QR code uses its alphanumeric mode, which needs fewer modules than the byte mode.
 * Schemes and hosts are case-insensitive, and the routes of the short codes are in uppercase.
 */
final readonly class QrCodeUrl
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'SHORT_URL_HOST')]
        private string $shortUrlHost,
    ) {
    }

    public function ofEquipment(Equipment $equipment): string
    {
        return $this->shortUrl('short_code_equipment', $equipment->shortCode);
    }

    public function ofUnit(EquipmentUnit $unit): string
    {
        return $this->shortUrl('short_code_unit', $unit->shortCode);
    }

    private function shortUrl(string $route, ShortCode $shortCode): string
    {
        $url = '' === $this->shortUrlHost
            ? $this->urls->generate($route, ['code' => $shortCode->value], UrlGeneratorInterface::ABSOLUTE_URL)
            : 'https://'.$this->shortUrlHost.$this->urls->generate($route, ['code' => $shortCode->value]);

        return strtoupper($url);
    }
}
