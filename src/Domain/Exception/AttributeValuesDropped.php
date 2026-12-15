<?php
declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * A change of the attributes of a category would drop values of its equipment, and the member hasn't confirmed this
 * number of values (ADR 0027).
 */
final class AttributeValuesDropped extends \DomainException implements Exception
{
    public function __construct(public private(set) int $count)
    {
        parent::__construct(\sprintf('The change of the attributes drops %d values. Confirm this number to save it.', $count));
    }
}
