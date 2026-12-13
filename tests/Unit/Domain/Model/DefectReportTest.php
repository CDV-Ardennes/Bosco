<?php
declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\DefectReportException;
use App\Domain\Model\Association;
use App\Domain\Model\Category;
use App\Domain\Model\DefectReport;
use App\Domain\Model\DefectReportStatus;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Service\SlugGenerator;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\EquipmentDetails;
use App\Domain\ValueObject\Reporter;
use App\Domain\ValueObject\Slug;
use Finite\StateMachine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(DefectReport::class)]
final class DefectReportTest extends TestCase
{
    use ClockSensitiveTrait;

    private Association $association;
    private User $member;

    protected function setUp(): void
    {
        $slugGenerator = self::createStub(SlugGenerator::class);
        $slugGenerator->method('generate')->willReturn(new Slug('club-de-voile'));
        $this->association = Association::register('Club de voile', $slugGenerator);
        $this->member = User::forAssociation($this->association, new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
    }

    public function testAReportIsPendingOnTheEquipmentOfItsAssociation(): void
    {
        self::mockTime('2026-12-14 10:00:00');
        $equipment = $this->individual();

        $report = DefectReport::submit($equipment, null, '  Flat tyre ', " Rear left.\nSince Sunday. ", $this->reporter());

        self::assertSame(DefectReportStatus::Pending, $report->status);
        self::assertTrue($report->isPending());
        self::assertSame($equipment->association, $report->association);
        self::assertSame($equipment, $report->equipment);
        self::assertNull($report->unit);
        self::assertSame('Flat tyre', $report->title);
        self::assertSame("Rear left.\nSince Sunday.", $report->description);
        self::assertSame('Camille', $report->reporterFirstName);
        self::assertSame('Martin', $report->reporterLastName);
        self::assertSame('camille@example.com', $report->reporterEmail->value);
        self::assertSame('06 12 34 56 78', $report->reporterPhone);
        self::assertNull($report->photoPath);
        self::assertNull($report->processedBy);
        self::assertNull($report->processedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-14 10:00:00'), $report->createdAt);
    }

    public function testAReportCanTargetAUnitOfAPooledEquipment(): void
    {
        $equipment = $this->pooled('M1', 'M2');
        $unit = $equipment->units()[1];

        $report = DefectReport::submit($equipment, $unit, 'Torn strap', 'The strap is torn.', $this->reporter());

        self::assertSame($unit, $report->unit);
    }

    public function testAPooledEquipmentCanBeReportedWithoutAUnit(): void
    {
        $equipment = $this->pooled('M1');
        $equipment->applyUnitTransition(new StateMachine(), $equipment->units()[0]->id, EquipmentState::DECOMMISSION);

        self::assertTrue(DefectReport::canReport($equipment, null));
        self::assertNull(DefectReport::submit($equipment, null, 'Missing vest', 'One vest is missing.', $this->reporter())->unit);
    }

    public function testAQuantityEquipmentCanBeReported(): void
    {
        $equipment = $this->quantity();

        self::assertTrue(DefectReport::canReport($equipment, null));
        self::assertSame($equipment, DefectReport::submit($equipment, null, 'Broken cone', 'One cone is broken.', $this->reporter())->equipment);
    }

    public function testADecommissionedEquipmentCannotBeReported(): void
    {
        $equipment = $this->individual();
        $equipment->applyTransition(new StateMachine(), EquipmentState::DECOMMISSION);

        self::assertFalse(DefectReport::canReport($equipment, null));
        $this->expectExceptionObject(DefectReportException::equipmentDecommissioned());

        DefectReport::submit($equipment, null, 'Flat tyre', 'Rear left.', $this->reporter());
    }

    public function testADecommissionedUnitCannotBeReported(): void
    {
        $equipment = $this->pooled('M1');
        $unit = $equipment->units()[0];
        $equipment->applyUnitTransition(new StateMachine(), $unit->id, EquipmentState::DECOMMISSION);

        self::assertFalse(DefectReport::canReport($equipment, $unit));
        $this->expectExceptionObject(DefectReportException::unitDecommissioned());

        DefectReport::submit($equipment, $unit, 'Torn strap', 'The strap is torn.', $this->reporter());
    }

    public function testAUnitOfAnotherEquipmentIsRefused(): void
    {
        $other = $this->pooled('M1');

        $this->expectExceptionObject(DefectReportException::unitNotAllowed());

        DefectReport::submit($this->pooled('M1'), $other->units()[0], 'Torn strap', 'The strap is torn.', $this->reporter());
    }

    public function testTheReportableUnitsLeaveOutTheDecommissionedUnits(): void
    {
        $equipment = $this->pooled('M2', 'M1', 'L1');
        [$l1, $m1, $m2] = $equipment->units();
        $equipment->applyUnitTransition(new StateMachine(), $m1->id, EquipmentState::DECOMMISSION);

        self::assertSame([$l1, $m2], DefectReport::reportableUnits($equipment));
        self::assertSame([], DefectReport::reportableUnits($this->individual()));
    }

    #[TestWith(['', 'Text', 'title'])]
    #[TestWith(['Title', '  ', 'description'])]
    public function testTheTitleAndTheDescriptionAreRequired(string $title, string $description, string $field): void
    {
        $this->expectExceptionObject(DefectReportException::emptyText($field));

        DefectReport::submit($this->individual(), null, $title, $description, $this->reporter());
    }

    public function testTheTitleHasAMaximumLength(): void
    {
        $this->expectExceptionObject(DefectReportException::textTooLong('title', DefectReport::TITLE_MAX_LENGTH));

        DefectReport::submit($this->individual(), null, str_repeat('a', DefectReport::TITLE_MAX_LENGTH + 1), 'Text', $this->reporter());
    }

    public function testAcknowledgingRecordsTheMemberAndTheTime(): void
    {
        $report = DefectReport::submit($this->individual(), null, 'Flat tyre', 'Rear left.', $this->reporter());
        self::mockTime('2026-12-15 08:30:00');

        $report->acknowledge($this->member);

        self::assertSame(DefectReportStatus::Acknowledged, $report->status);
        self::assertSame($this->member, $report->processedBy);
        self::assertEquals(new \DateTimeImmutable('2026-12-15 08:30:00'), $report->processedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-15 08:30:00'), $report->updatedAt);
    }

    public function testIgnoringRecordsTheMemberAndTheTime(): void
    {
        $report = DefectReport::submit($this->individual(), null, 'Flat tyre', 'Rear left.', $this->reporter());
        self::mockTime('2026-12-15 08:30:00');

        $report->ignore($this->member);

        self::assertSame(DefectReportStatus::Ignored, $report->status);
        self::assertSame($this->member, $report->processedBy);
        self::assertEquals(new \DateTimeImmutable('2026-12-15 08:30:00'), $report->processedAt);
    }

    #[TestWith(['acknowledge', 'ignore'])]
    #[TestWith(['ignore', 'acknowledge'])]
    #[TestWith(['acknowledge', 'acknowledge'])]
    public function testAProcessedReportIsFinal(string $first, string $second): void
    {
        $report = DefectReport::submit($this->individual(), null, 'Flat tyre', 'Rear left.', $this->reporter());
        $report->{$first}($this->member);

        $this->expectExceptionObject(DefectReportException::alreadyProcessed());

        $report->{$second}($this->member);
    }

    public function testAnIndividualEquipmentInServiceCanBePutOutOfService(): void
    {
        self::assertTrue(DefectReport::submit($this->individual(), null, 'Flat tyre', 'Rear left.', $this->reporter())->canPutOutOfService());
    }

    public function testAUnitInServiceCanBePutOutOfService(): void
    {
        $equipment = $this->pooled('M1');

        self::assertTrue(DefectReport::submit($equipment, $equipment->units()[0], 'Torn strap', 'Torn.', $this->reporter())->canPutOutOfService());
    }

    public function testAQuantityEquipmentOrAPooledReportWithoutUnitIsNeverPutOutOfService(): void
    {
        self::assertFalse(DefectReport::submit($this->quantity(), null, 'Broken cone', 'Broken.', $this->reporter())->canPutOutOfService());
        self::assertFalse(DefectReport::submit($this->pooled('M1'), null, 'Missing vest', 'Missing.', $this->reporter())->canPutOutOfService());
    }

    #[TestWith([EquipmentState::Planned])]
    #[TestWith([EquipmentState::OutOfService])]
    #[TestWith([EquipmentState::Missing])]
    public function testAnItemWithoutATransitionToOutOfServiceCannotBePutOutOfService(EquipmentState $state): void
    {
        $equipment = $this->individual(EquipmentState::Planned === $state ? EquipmentState::Planned : EquipmentState::InService);
        $report = DefectReport::submit($equipment, null, 'Flat tyre', 'Rear left.', $this->reporter());
        $equipment->changeStateTo(new StateMachine(), $state);

        self::assertFalse($report->canPutOutOfService());
    }

    public function testThePhotoGoesInTheDirectoryOfTheEquipmentOrOfTheUnit(): void
    {
        $individual = $this->individual();
        $report = DefectReport::submit($individual, null, 'Flat tyre', 'Rear left.', $this->reporter());
        $pooled = $this->pooled('M1');
        $unit = $pooled->units()[0];
        $unitReport = DefectReport::submit($pooled, $unit, 'Torn strap', 'Torn.', $this->reporter());

        self::assertSame($this->association->id.'/'.$individual->id.'/defect-reports/'.$report->id.'.jpg', $report->photoPathFor('JPG'));
        self::assertSame($this->association->id.'/'.$pooled->id.'/'.$unit->id.'/defect-reports/'.$unitReport->id.'.png', $unitReport->photoPathFor('png'));
    }

    public function testAttachingAPhotoKeepsItsPath(): void
    {
        $report = DefectReport::submit($this->individual(), null, 'Flat tyre', 'Rear left.', $this->reporter());

        $report->attachPhoto('a/b/defect-reports/c.jpg');

        self::assertSame('a/b/defect-reports/c.jpg', $report->photoPath);
    }

    private function reporter(): Reporter
    {
        return new Reporter('Camille', 'Martin', new Email('camille@example.com'), '06 12 34 56 78');
    }

    private function category(ProcessingMode $processingMode): Category
    {
        return new Category($this->association, 'Catégorie', $processingMode);
    }

    private function individual(EquipmentState $state = EquipmentState::InService): Equipment
    {
        return Equipment::individual($this->category(ProcessingMode::Individual), new EquipmentDetails('Minibus', new \DateTimeImmutable('2024-03-15')), null, $state);
    }

    private function quantity(): Equipment
    {
        return Equipment::quantity($this->category(ProcessingMode::Quantity), new EquipmentDetails('Plots', new \DateTimeImmutable('2024-03-15')), 24, EquipmentState::InService);
    }

    private function pooled(string ...$labels): Equipment
    {
        $equipment = Equipment::pooled($this->category(ProcessingMode::Pooled), new EquipmentDetails('Gilets', new \DateTimeImmutable('2024-03-15')));
        foreach ($labels as $label) {
            $equipment->addUnit($label, EquipmentState::InService);
        }

        return $equipment;
    }
}
