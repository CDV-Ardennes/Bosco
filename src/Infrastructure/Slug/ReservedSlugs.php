<?php
declare(strict_types=1);

namespace App\Infrastructure\Slug;

use App\Domain\ValueObject\Slug;

/**
 * The slugs that no association can have, because a URL of the platform starts with them (ADR 0035): the pages of the
 * association would answer another page, or another firewall. ReservedSlugsTest compares the list with the routes.
 */
final readonly class ReservedSlugs
{
    public const array ALL = [
        'admin',
        'aide',
        'api',
        // The next three have no route: they are folders of public/, and the "dev" firewall ignores two of them.
        'assets',
        'build',
        'bundles',
        'connexion',
        'contact',
        'demo',
        'fonctionnalites',
        'healthz',
        'login',
        'logout',
        'mcp',
        'offline',
        'oidc',
        'tableau-de-bord',
        'tarifs',
    ];

    public static function contains(Slug $slug): bool
    {
        return \in_array($slug->value, self::ALL, true);
    }
}
