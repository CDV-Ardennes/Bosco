<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\DefectReport;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\DefectReport\SubmitDefectReport;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Id\EquipmentUnitId;
use App\Domain\ValueObject\Reporter;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\Photo\Base64Photo;

/**
 * @implements ProcessorInterface<CreateDefectReportInput, CreateDefectReport>
 */
final readonly class CreateDefectReportProcessor implements ProcessorInterface
{
    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private SubmitDefectReport $submitDefectReport,
        private Base64Photo $base64Photo,
        private CurrentMember $currentMember,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CreateDefectReport
    {
        $user = $this->currentMember->user();
        $associationId = $this->currentMember->association()->id;
        $equipmentId = new EquipmentId($data->equipmentId);

        $unitId = null === $data->unitId ? null : new EquipmentUnitId($data->unitId);
        if (null === $unitId && null !== $data->unitLabel) {
            $unitId = $this->equipmentRepository->get($associationId, $equipmentId)->unitByLabel($data->unitLabel)->id;
        }

        $photo = null === $data->photoBase64 ? null : $this->base64Photo->decode($data->photoBase64);
        try {
            $report = ($this->submitDefectReport)(
                $associationId,
                $equipmentId,
                $unitId,
                $data->title,
                $data->description,
                new Reporter($user->firstName, $user->lastName, $user->email),
                $photo,
            );
        } finally {
            if (null !== $photo) {
                fclose($photo->contents);
            }
        }

        return CreateDefectReport::fromReport($report);
    }
}
