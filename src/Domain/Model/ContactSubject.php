<?php
declare(strict_types=1);

namespace App\Domain\Model;

/**
 * The subject of a message sent through the contact form (ADR 0031). The values are the values of the query parameter
 * "sujet" of the form.
 */
enum ContactSubject: string
{
    case Registration = 'inscription';
    case Question = 'question';
    case Problem = 'probleme';
    case Other = 'autre';
}
