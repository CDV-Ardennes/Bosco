<?php
declare(strict_types=1);

namespace App\Infrastructure\QrCode;

use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentUnit;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The URL that the QR code of an equipment or of a unit holds (ADR 0029).
 */
final readonly class QrCodeUrl
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'SHORT_URL_HOST')]
        private string $shortUrlHost,
    ) {
    }

    /**
     * The absolute URL of the public page of the equipment. An equipment has no short code.
     */
    public function ofEquipment(Equipment $equipment): string
    {
        return $this->urls->generate('public_item', [
            'slug' => $equipment->association->slug->value,
            'id' => (string) $equipment->id,
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * The short URL of the unit, on the short host when there is one, else on the host of the request. The URL is in
     * uppercase, so that the QR code uses its alphanumeric mode, which needs fewer modules than the byte mode. Schemes
     * and hosts are case-insensitive, and the route of the short code is in uppercase.
     */
    public function ofUnit(EquipmentUnit $unit): string
    {
        $url = '' === $this->shortUrlHost
            ? $this->urls->generate('short_code', ['code' => $unit->shortCode->value], UrlGeneratorInterface::ABSOLUTE_URL)
            : 'https://'.$this->shortUrlHost.$this->urls->generate('short_code', ['code' => $unit->shortCode->value]);

        return strtoupper($url);
    }
}
