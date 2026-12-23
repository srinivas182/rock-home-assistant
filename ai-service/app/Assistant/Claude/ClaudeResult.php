<?php

namespace App\Assistant\Claude;

/**
 * One Messages API response.
 */
final class ClaudeResult
{
    /**
     * @param  array<int, array>  $content  Raw content blocks (text, tool_use)
     */
    public function __construct(
        public readonly array $content,
        public readonly string $stopReason,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly string $model,
    ) {}

    public static function fromResponse(array $json): self
    {
        $usage = $json['usage'] ?? [];

        return new self(
            content: $json['content'] ?? [],
            stopReason: (string) ($json['stop_reason'] ?? 'end_turn'),
            inputTokens: (int) ($usage['input_tokens'] ?? 0) + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0),
            outputTokens: (int) ($usage['output_tokens'] ?? 0),
            model: (string) ($json['model'] ?? ''),
        );
    }

    /** @return array<int, array{id:string,name:string,input:array}> */
    public function toolUses(): array
    {
        return array_values(array_filter($this->content, fn ($b) => ($b['type'] ?? '') === 'tool_use'));
    }

    public function text(): string
    {
        $parts = [];
        foreach ($this->content as $block) {
            if (($block['type'] ?? '') === 'text') {
                $parts[] = $block['text'];
            }
        }

        return trim(implode("\n\n", $parts));
    }
}
