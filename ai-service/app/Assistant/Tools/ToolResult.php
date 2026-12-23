<?php

namespace App\Assistant\Tools;

/**
 * Data a tool returns, plus what the audit log and the answer's source list need.
 */
final class ToolResult
{
    public function __construct(
        public readonly array $data,
        public readonly string $source,
        public readonly ?int $rowCount = null,
        public readonly ?string $sql = null,
        public readonly array $actions = [],
    ) {}

    public static function error(string $message, string $source = 'error'): self
    {
        return new self(['error' => $message], $source);
    }

    public function isError(): bool
    {
        return isset($this->data['error']) && count($this->data) === 1;
    }
}
