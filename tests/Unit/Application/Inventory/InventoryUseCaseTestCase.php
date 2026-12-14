<?php
declare(strict_types=1);

namespace App\Tests\Unit\Application\Inventory;

use App\Application\Inventory\InventorySheetSaver;
use App\Application\Notification\NotifyAssociation;
use App\Domain\Model\Equipment;
use App\Domain\Model\EquipmentState;
use App\Domain\Model\Inventory;
use App\Domain\Model\ProcessingMode;
use App\Domain\Model\User;
use App\Domain\Repository\EquipmentRepository;
use App\Domain\Repository\InventoryRepository;
use App\Domain\Repository\NotificationRepository;
use App\Domain\Service\LiveUpdatePublisher;
use App\Domain\Service\NotificationMailer;
use App\Domain\Service\PhotoStorage;
use App\Domain\Service\TransactionRunner;
use App\Domain\ValueObject\Email;
use Finite\StateMachine;
use Psr\Log\NullLogger;

abstract class InventoryUseCaseTestCase extends EquipmentUseCaseTestCase
{
    /**
     * A transaction runner that runs the operation, and counts the transactions.
     */
    protected static function transactionRunner(int &$transactions = 0): TransactionRunner
    {
        return new class($transactions) implements TransactionRunner {
            public function __construct(private int &$transactions)
            {
            }

            public function run(callable $operation): mixed
            {
                ++$this->transactions;

                return $operation();
            }
        };
    }

    /**
     * @return resource
     */
    protected static function photo(): mixed
    {
        return fopen('php://memory', 'r') ?: throw new \RuntimeException('No memory stream.');
    }

    protected static function inventoryOf(Equipment $equipment): Inventory
    {
        return Inventory::start($equipment, null);
    }

    protected static function user(Equipment $equipment): User
    {
        return User::forAssociation($equipment->association, new Email('jane@example.com'), 'Jane', 'Doe', 'hash');
    }

    protected static function quantity(int $quantity = 24): Equipment
    {
        return Equipment::quantity(self::category(ProcessingMode::Quantity), self::details(), $quantity, EquipmentState::InService);
    }

    protected static function individual(EquipmentState $state = EquipmentState::InService): Equipment
    {
        return Equipment::individual(self::category(ProcessingMode::Individual), self::details(), null, $state);
    }

    protected static function pooled(string ...$labels): Equipment
    {
        $equipment = Equipment::pooled(self::category(ProcessingMode::Pooled), self::details());
        foreach ($labels as $label) {
            $equipment->addUnit($label, EquipmentState::InService);
        }

        return $equipment;
    }

    protected function saver(
        ?EquipmentRepository $equipmentRepository = null,
        ?InventoryRepository $inventoryRepository = null,
        ?PhotoStorage $photoStorage = null,
        ?TransactionRunner $transactionRunner = null,
    ): InventorySheetSaver {
        return new InventorySheetSaver(
            $equipmentRepository ?? self::createStub(EquipmentRepository::class),
            $inventoryRepository ?? self::createStub(InventoryRepository::class),
            $photoStorage ?? self::createStub(PhotoStorage::class),
            $transactionRunner ?? self::transactionRunner(),
            new StateMachine(),
        );
    }

    protected static function notifyAssociation(?NotificationRepository $notificationRepository = null, ?NotificationMailer $notificationMailer = null): NotifyAssociation
    {
        return new NotifyAssociation(
            $notificationRepository ?? self::createStub(NotificationRepository::class),
            $notificationMailer ?? self::createStub(NotificationMailer::class),
            self::createStub(LiveUpdatePublisher::class),
            new NullLogger(),
        );
    }
}
