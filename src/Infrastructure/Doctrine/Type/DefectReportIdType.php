<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Type;

use App\Domain\ValueObject\Id\DefectReportId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractIdType<DefectReportId>
 */
#[AsDbalType(self::NAME)]
final class DefectReportIdType extends AbstractIdType
{
    public const string NAME = 'defect_report_id';

    protected function valueClass(): string
    {
        return DefectReportId::class;
    }
}
