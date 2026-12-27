<?php
declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * A storage location that equipment or units reference can't be deleted (ADR 0012).
 */
final class StorageLocationInUse extends \DomainException implements Exception
{
    /**
     * @param int $count the number of equipment and units that reference the location
     */
    public function __construct(public private(set) int $count)
    {
        parent::__construct(\sprintf('The storage location cannot be deleted: %d equipment or units use it.', $count));
    }
}
