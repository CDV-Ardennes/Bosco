<?php
declare(strict_types=1);

namespace App\Infrastructure\DataFixtures\Factory;

use App\Application\Notification\NewDefectReportNotification;
use App\Domain\Model\Notification;
use App\Domain\Notification\AssociationNotificationPayload;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\lazy;

/**
 * Notifies an association with a payload, by default the notification of a new defect report. read() marks it as read.
 *
 * @extends PersistentObjectFactory<Notification>
 */
final class NotificationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Notification::class;
    }

    public function read(): static
    {
        return $this->with(['read' => true]);
    }

    protected function defaults(): array
    {
        return [
            'payload' => lazy(static fn (): AssociationNotificationPayload => NewDefectReportNotification::fromDefectReport(DefectReportFactory::createOne())),
            'read' => false,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Notification {
            \assert($attributes['payload'] instanceof AssociationNotificationPayload);
            $notification = Notification::notify($attributes['payload']);
            if (true === $attributes['read']) {
                $notification->markAsRead();
            }

            return $notification;
        });
    }
}
