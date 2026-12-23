<?php

namespace App\Assistant\Chat;

/**
 * What the widget receives for one question.
 */
final class ChatReply
{
    public function __construct(
        public readonly string $conversationId,
        public readonly ?int $messageId,
        public readonly string $answer,
        public readonly array $sources = [],
        public readonly array $actions = [],
        public readonly bool $limited = false,
    ) {}

    public function toArray(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'message_id' => $this->messageId,
            'answer' => $this->answer,
            'sources' => array_values(array_unique($this->sources)),
            'actions' => $this->actions,
            'limited' => $this->limited,
        ];
    }
}
