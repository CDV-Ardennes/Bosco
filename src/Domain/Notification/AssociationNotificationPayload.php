<?php
declare(strict_types=1);

namespace App\Domain\Notification;

use App\Domain\Model\Association;

/**
 * What a notification says to the admins of an association, and where its action leads (ADR 0020). Each kind of event
 * has its own immutable class, built with a named constructor, and NotifyAssociation stores and sends it.
 *
 * The texts are translation keys of the "messages" domain, because the domain has no French text (ADR 0008).
 */
interface AssociationNotificationPayload
{
    public function association(): Association;

    public function titleKey(): string;

    public function descriptionKey(): string;

    /**
     * @return array<string, string> the parameters of both translation keys, such as ['%equipment%' => 'Minibus']
     */
    public function parameters(): array;

    /**
     * The name of the Symfony route of the action.
     */
    public function actionRoute(): string;

    /**
     * @return array<string, string> the parameters of the action route, without the slug of the association: the page
     *                               adds the current slug when it generates the link
     */
    public function actionParams(): array;

    /**
     * Whether the admins of the association also get the notification by email.
     */
    public function shouldSendEmail(): bool;
}
