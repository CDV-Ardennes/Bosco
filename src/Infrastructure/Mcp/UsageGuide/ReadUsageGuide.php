<?php
declare(strict_types=1);

namespace App\Infrastructure\Mcp\UsageGuide;

use ApiPlatform\Metadata\McpTool;
use App\Domain\Model\Equipment;
use App\Domain\Model\UsageGuideText;
use App\Infrastructure\Security\AssociationVoter;

#[McpTool(
    name: 'read_usage_guide',
    description: 'Returns the text of the usage guide (a PDF: how to rig, start, use or store it) of one piece of equipment. The units of a pooled equipment share its guide. A long text is cut, and "truncated" says so. When there is no text, "message" says why.',
    annotations: ['readOnlyHint' => true],
    security: 'is_granted("'.AssociationVoter::MEMBER.'", user.association)',
    input: ReadUsageGuideInput::class,
    processor: ReadUsageGuideProcessor::class,
)]
final readonly class ReadUsageGuide
{
    public const int MAX_LENGTH = 50_000;

    public function __construct(
        public string $equipmentId,
        public string $equipmentName,
        /** the text of the guide, its first 50,000 characters at most */
        public ?string $text,
        /** whether the guide is longer than the text */
        public bool $truncated,
        /** why there is no text, or that the text is cut */
        public ?string $message,
    ) {
    }

    /**
     * @param UsageGuideText|null $text of the current guide of the equipment
     */
    public static function of(Equipment $equipment, ?UsageGuideText $text): self
    {
        $content = $text?->content;
        $message = match (true) {
            null === $equipment->usageGuidePath => 'This equipment has no usage guide.',
            null === $content => 'The text of the usage guide is not available: Bosco has not finished reading the PDF, or could not read it. The guide itself is on the page of the equipment.',
            '' === $content => 'The usage guide has no readable text: it is probably a scanned PDF. The guide itself is on the page of the equipment.',
            default => null,
        };
        if (null !== $message) {
            return new self((string) $equipment->id, $equipment->name, null, false, $message);
        }

        $truncated = mb_strlen($content) > self::MAX_LENGTH;

        return new self(
            (string) $equipment->id,
            $equipment->name,
            $truncated ? mb_substr($content, 0, self::MAX_LENGTH) : $content,
            $truncated,
            $truncated ? \sprintf('The usage guide is cut: this is the start of the text, %d characters out of %d.', self::MAX_LENGTH, mb_strlen($content)) : null,
        );
    }
}
