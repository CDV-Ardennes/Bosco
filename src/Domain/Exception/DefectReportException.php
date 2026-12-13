<?php
declare(strict_types=1);

namespace App\Domain\Exception;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\DefectReportId;

final class DefectReportException extends \DomainException implements Exception
{
    public static function notFound(AssociationId $associationId, DefectReportId $id): self
    {
        return new self(\sprintf('Defect report "%s" not found in association "%s".', $id, $associationId));
    }

    public static function equipmentDecommissioned(): self
    {
        return new self('A decommissioned equipment cannot be reported.');
    }

    public static function unitDecommissioned(): self
    {
        return new self('A decommissioned unit cannot be reported.');
    }

    public static function unitNotAllowed(): self
    {
        return new self('The unit does not belong to the reported equipment.');
    }

    public static function alreadyProcessed(): self
    {
        return new self('The defect report is already acknowledged or ignored.');
    }

    public static function cannotPutOutOfService(): self
    {
        return new self('The reported item cannot be put out of service.');
    }

    public static function emptyText(string $field): self
    {
        return new self(\sprintf('The %s of a defect report cannot be empty.', $field));
    }

    public static function textTooLong(string $field, int $maxLength): self
    {
        return new self(\sprintf('The %s of a defect report cannot be longer than %d characters.', $field, $maxLength));
    }
}
