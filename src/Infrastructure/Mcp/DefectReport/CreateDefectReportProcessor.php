<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\DefectReport;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\DefectReport\SubmitDefectReport;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\ValueObject\Id\EquipmentId;
use App\Domain\ValueObject\Reporter;
use App\Infrastructure\Mcp\CurrentMember;
use App\Infrastructure\Mcp\Photo\Base64Photo;
use App\Infrastructure\Mcp\UnitArgument;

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
        $equipment = $this->equipmentRepository->get($associationId, new EquipmentId($data->equipmentId));
        $unitId = UnitArgument::of($equipment, $data->unitId, $data->unitLabel)?->id;

        $photo = null === $data->photoBase64 ? null : $this->base64Photo->decode($data->photoBase64);
        $report = ($this->submitDefectReport)(
            $associationId,
            $equipment->id,
            $unitId,
            $data->title,
            $data->description,
            // A user gets their names at their first login with Coupée (ADR 0034): the email stands for a missing one.
            new Reporter($user->firstName ?? $user->email->value, $user->lastName ?? $user->email->value, $user->email),
            $photo,
        );

        return CreateDefectReport::fromReport($report);
    }
}
