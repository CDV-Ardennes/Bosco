<?php
declare(strict_types=1);

namespace App\Infrastructure\Ai;

use App\Domain\Exception\ChatException;
use App\Domain\Model\Conversation;
use App\Domain\Service\PhotoStorage;
use Symfony\AI\Agent\Bridge\Mcp\McpToolbox;
use Symfony\AI\Agent\Toolbox\ToolboxInterface;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The tools of the chatbot: the MCP tools of the user of the conversation (ADR 0024). The toolbox of the agent
 * "assistant" has no local tool, so this class replaces it.
 *
 * - A write that needs a confirmation doesn't run: the model reads that it waits for the user, and the turn saves it
 *   as a pending action. Only record_inventory_sheet and validate_inventory_sheet write with no
 *   confirmation.
 * - The model can't copy the bytes of a photo into an argument. The tools that take a photo get a "photoId" argument
 *   instead, the id of a photo of the conversation, and the toolbox sends the photo in base64.
 */
#[AsDecorator('ai.toolbox.assistant')]
final class ChatToolbox implements ToolboxInterface, ResetInterface
{
    /** The MCP tools that wait for the confirmation of the user. */
    public const array CONFIRMED_TOOLS = ['add_category_attributes', 'apply_equipment_transition', 'create_category', 'create_defect_report', 'import_equipment', 'plan_maintenance_operation', 'record_maintenance', 'set_equipment_attributes', 'start_or_resume_inventory'];

    private const string PHOTO_ARGUMENT = 'photoBase64';
    private const string PHOTO_ID_ARGUMENT = 'photoId';

    private ?Conversation $conversation = null;
    private ?McpToolbox $mcp = null;

    /** @var list<string> */
    private array $pendingCallIds = [];

    public function __construct(
        private readonly McpToolsetFactory $mcpToolsetFactory,
        private readonly PhotoStorage $photoStorage,
    ) {
    }

    /**
     * Connects the toolbox to the MCP server on behalf of the user of the conversation, for one turn.
     */
    public function begin(Conversation $conversation): void
    {
        $this->reset();
        $this->conversation = $conversation;
        $this->mcp = new McpToolbox($this->mcpToolsetFactory->forUser($conversation->user));
    }

    public function reset(): void
    {
        $this->conversation = null;
        $this->mcp = null;
        $this->pendingCallIds = [];
    }

    /**
     * Whether the call of this id waits for the confirmation of the user.
     */
    public function isPending(string $toolCallId): bool
    {
        return \in_array($toolCallId, $this->pendingCallIds, true);
    }

    public function getTools(): array
    {
        return array_map($this->withPhotoId(...), $this->mcp?->getTools() ?? []);
    }

    public function execute(ToolCall $toolCall): ToolResult
    {
        $remoteName = $this->remoteName($toolCall);
        if (null !== $remoteName && \in_array($remoteName, self::CONFIRMED_TOOLS, true)) {
            $this->pendingCallIds[] = $toolCall->getId();

            return new ToolResult($toolCall, Conversation::PENDING_ACTION_RESULT);
        }

        return $this->run($toolCall);
    }

    /**
     * Runs a call that the user confirmed.
     */
    public function executeConfirmed(ToolCall $toolCall): ToolResult
    {
        return $this->run($toolCall);
    }

    private function run(ToolCall $toolCall): ToolResult
    {
        if (null === $this->mcp || null === $this->conversation) {
            throw new \LogicException('The chat toolbox is used outside of a turn.');
        }

        $arguments = $toolCall->getArguments();
        if (\array_key_exists(self::PHOTO_ID_ARGUMENT, $arguments)) {
            $photoId = $arguments[self::PHOTO_ID_ARGUMENT];
            unset($arguments[self::PHOTO_ID_ARGUMENT]);
            if (\is_string($photoId) && '' !== $photoId) {
                try {
                    $arguments[self::PHOTO_ARGUMENT] = $this->photoBase64($this->conversation, $photoId);
                } catch (ChatException) {
                    return new ToolResult($toolCall, \sprintf('Erreur : aucune photo de cette conversation n’a l’identifiant « %s ».', $photoId));
                }
            }
        }

        return $this->mcp->execute(new ToolCall($toolCall->getId(), $toolCall->getName(), $arguments, $toolCall->getSignature()));
    }

    private function remoteName(ToolCall $toolCall): ?string
    {
        foreach ($this->getTools() as $tool) {
            if ($tool->getName() === $toolCall->getName()) {
                return $tool->getReference()->getMethod();
            }
        }

        return null;
    }

    private function withPhotoId(Tool $tool): Tool
    {
        $parameters = $tool->getParameters();
        if (!isset($parameters['properties'][self::PHOTO_ARGUMENT])) {
            return $tool;
        }

        unset($parameters['properties'][self::PHOTO_ARGUMENT]);
        $parameters['properties'][self::PHOTO_ID_ARGUMENT] = [
            'type' => 'string',
            'description' => 'The photoId of a photo that the user attached to a message of this conversation.',
        ];
        $parameters['required'] = array_map(
            static fn (string $name): string => self::PHOTO_ARGUMENT === $name ? self::PHOTO_ID_ARGUMENT : $name,
            $parameters['required'],
        );

        return new Tool($tool->getReference(), $tool->getName(), $tool->getDescription(), $parameters, $tool->getMetadata());
    }

    private function photoBase64(Conversation $conversation, string $photoId): string
    {
        $stream = $this->photoStorage->read($conversation->photoPath($photoId));
        try {
            return base64_encode((string) stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }
}
