<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\Prompt;

use Mcp\Capability\Attribute\McpPrompt;
use Mcp\Schema\Content\PromptMessage;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\Role;

/**
 * Guides a model with vision to report a defect from a photo of the damaged item (ADR 0021).
 */
#[McpPrompt(
    name: 'report_defect_from_photo',
    title: 'Report a defect from a photo',
    description: 'Find the damaged item from a photo and its mark, then report the defect with the photo.',
)]
final readonly class ReportDefectFromPhoto
{
    /**
     * @return list<PromptMessage>
     */
    public function __invoke(): array
    {
        return [new PromptMessage(Role::User, new TextContent(<<<'TEXT'
            Report a defect in Bosco, with the photo that I send and what I tell you.

            1. Read the mark on the item (a unit label such as "M4" or "XL5", an internal reference or a serial
               number) and look at what the item is.
            2. Find the equipment with list_equipment, with the mark or the kind of item as query. For a pooled
               equipment, call get_equipment and find the unit whose label matches the mark, without regard to
               case, spaces or dashes.
            3. Tell me which equipment and which unit you found, and wait for my confirmation. When you find none,
               or more than one, ask me. Never guess.
            4. Write a short title and a factual description of the defect: what you see on the photo and what I
               told you. Don't invent a cause.
            5. Call create_defect_report with the equipmentId, the unitId when there is one, the title, the
               description, and the photo when your client can send its bytes.

            Answer in my language, French by default.
            TEXT))];
    }
}
