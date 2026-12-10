<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * How the equipment of a category is tracked.
 */
enum ProcessingMode: string
{
    /** The equipment is counted, and its units are not identified. */
    case Quantity = 'quantity';

    /** Each unit is identified, and the units of the category are interchangeable. */
    case Pooled = 'pooled';

    /** Each item is unique. */
    case Individual = 'individual';
}
