<?php
declare(strict_types=1);

namespace App\Infrastructure\Help;

/**
 * The sections of the public help pages, in the order of the index. The value is the last part of the URL, the name of
 * the template (templates/help/section) and the key of the texts (translations/help.fr.yaml).
 */
enum HelpSection: string
{
    case Equipment = 'materiel';
    case QrCodes = 'qr-codes';
    case Inventories = 'inventaires';
    case DefectReports = 'signalements';
    case Maintenance = 'entretien';
    case Valuation = 'valorisation';
    case InventoryBook = 'livret-inventaire';
    case Notifications = 'notifications';
    case Members = 'membres';
    case Assistant = 'assistant';

    /**
     * Only the admins of an association open the pages that the section describes (ADR 0011).
     */
    public function isForAdmins(): bool
    {
        return match ($this) {
            self::Maintenance, self::Valuation, self::InventoryBook, self::Notifications, self::Members => true,
            default => false,
        };
    }

    /**
     * The section describes the paid option of the pricing page (ADR 0033).
     */
    public function isPaid(): bool
    {
        return self::Assistant === $this;
    }
}
