<?php
declare(strict_types=1);

namespace App\Application\Audit;

use App\Domain\Event\RecordedEvent;
use App\Domain\Model\AuditLog;
use App\Domain\Repository\AuditLogRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class RecordAuditLog
{
    public function __construct(private AuditLogRepository $auditLogRepository)
    {
    }

    public function __invoke(RecordedEvent $recorded): void
    {
        $this->auditLogRepository->add(AuditLog::record($recorded));
    }
}
