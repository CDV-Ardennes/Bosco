<?php
declare(strict_types=1);

namespace App\Infrastructure\Controller\InventoryBook;

use App\Domain\InventoryBook\InventoryBook;
use App\Domain\Model\Association;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\MaintenanceOperationRepository;
use App\Domain\Repository\MaintenanceRepository;
use App\Infrastructure\Pdf\PdfDocuments;
use App\Infrastructure\Security\AssociationVoter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The inventory book of the association, a PDF document (issue #56, ADR 0032). It shows the current values, which
 * only the admins see (ADR 0012).
 */
#[Route(
    '/{slug}/livret-inventaire',
    name: 'inventory_book',
    requirements: ['slug' => Requirement::ASCII_SLUG],
    methods: ['GET'],
)]
#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]
final readonly class ShowInventoryBook
{
    private const int LATEST_MAINTENANCES = 3;

    public function __construct(
        private EquipmentRepository $equipmentRepository,
        private MaintenanceRepository $maintenanceRepository,
        private MaintenanceOperationRepository $maintenanceOperationRepository,
        private ClockInterface $clock,
        private PdfDocuments $pdfDocuments,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Association $association): Response
    {
        $today = $this->clock->now();

        return $this->pdfDocuments->stream(
            template: 'inventory_book/pdf.html.twig',
            context: [
                'association' => $association,
                'book' => InventoryBook::of(
                    $this->equipmentRepository->listForValuation($association->id),
                    $this->maintenanceRepository->listLatestByEquipment($association->id, self::LATEST_MAINTENANCES),
                    $this->maintenanceOperationRepository->listPlanned($association->id),
                ),
                'today' => $today,
            ],
            fileName: 'livret-inventaire-'.$association->slug->value.'-'.$today->format('Y-m-d'),
            backUrl: $this->urlGenerator->generate('equipment_valuation', ['slug' => $association->slug->value]),
            backLabel: $this->translator->trans('equipment.valuation.title'),
        );
    }
}
