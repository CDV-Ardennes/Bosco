<?php
declare(strict_types=1);

namespace App\Infrastructure\Mercure;

use App\Domain\ValueObject\Id\AssociationId;
use App\Domain\ValueObject\Id\InventoryId;
use App\Domain\ValueObject\Id\UserId;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The Mercure topics of an association, and the grants of its members (ADR 0022). A topic contains ids only, never
 * the slug, because the slug can change. The base is the default URI of the router, so the web process, the worker
 * and the console build the same topics.
 */
final readonly class Topics
{
    private string $base;

    public function __construct(#[Autowire('%env(DEFAULT_URI)%')] string $baseUri)
    {
        $this->base = rtrim($baseUri, '/');
    }

    /**
     * The sessions of the association: the dashboard lists the sessions in progress.
     */
    public function inventories(AssociationId $associationId): string
    {
        return \sprintf('%s/associations/%s/inventories', $this->base, $associationId);
    }

    public function inventory(AssociationId $associationId, InventoryId $inventoryId): string
    {
        return \sprintf('%s/%s', $this->inventories($associationId), $inventoryId);
    }

    /**
     * The notifications of the association, for its admins only (ADR 0020).
     */
    public function notifications(AssociationId $associationId): string
    {
        return \sprintf('%s/associations/%s/notifications', $this->base, $associationId);
    }

    /**
     * The chatbot of a member (ADR 0024): the chunks of the answers. Only this member receives it.
     */
    public function chat(AssociationId $associationId, UserId $userId): string
    {
        return \sprintf('%s/associations/%s/users/%s/chat', $this->base, $associationId, $userId);
    }

    /**
     * The topics that a member may subscribe to, as a map of Mercure matchers. The grant covers every topic of the
     * association, not only the topics of the page: two tabs on different pages don't overwrite each other's access. The
     * chat topic is the member's own: a super admin who impersonates the member doesn't get it (ADR 0036).
     *
     * @return array{exact: list<string>, urlpattern: list<string>}
     */
    public function grants(AssociationId $associationId, UserId $userId, bool $admin, bool $chat): array
    {
        $exact = [$this->inventories($associationId)];
        if ($chat) {
            $exact[] = $this->chat($associationId, $userId);
        }
        if ($admin) {
            $exact[] = $this->notifications($associationId);
        }

        return ['exact' => $exact, 'urlpattern' => [$this->inventories($associationId).'/:id']];
    }
}
