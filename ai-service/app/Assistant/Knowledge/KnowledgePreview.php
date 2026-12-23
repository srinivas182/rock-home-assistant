<?php

namespace App\Assistant\Knowledge;

use App\Assistant\Claude\ClaudeClient;
use App\Assistant\Identity\Role;
use App\Assistant\Usage\UsageMeter;
use Throwable;

/**
 * "Test before you publish": shows which passages an audience would get for
 * a question, including drafts, and optionally the answer Claude would write
 * from them. Uses knowledge only, never platform data. Cost is recorded
 * under the "test" channel and counts toward the daily cap.
 */
class KnowledgePreview
{
    public function __construct(
        private readonly KnowledgeSearch $search,
        private readonly ClaudeClient $claude,
        private readonly UsageMeter $usage,
    ) {}

    /**
     * @return array{passages: array, answer: ?string, error: ?string}
     */
    public function run(string $question, Role $askAs, bool $includeDrafts, bool $withAnswer): array
    {
        $audiences = Audience::readableBy($askAs);
        $passages = $this->search->search($question, $audiences, 5, $includeDrafts);

        if (! $withAnswer) {
            return ['passages' => $passages, 'answer' => null, 'error' => null];
        }
        if ($this->usage->capReached()) {
            return ['passages' => $passages, 'answer' => null, 'error' => 'The daily spending cap has been reached.'];
        }

        $context = $passages === []
            ? 'No passages matched.'
            : implode("\n\n", array_map(fn ($p) => "[{$p['title']}".($p['page'] ? ", page {$p['page']}" : '')."]\n{$p['content']}", $passages));

        $system = 'You are previewing how the '.config('assistant.brand').' assistant would answer a '
            .($askAs === Role::Visitor ? 'website visitor' : strtolower($askAs->label()))
            .'. Answer ONLY from the passages provided. If they do not answer the question, say exactly what is missing. '
            .'Two to four sentences. US English.';

        try {
            $model = $askAs === Role::Visitor ? config('assistant.claude.public_model') : config('assistant.claude.model');
            $result = $this->claude->send($model, $system, [[
                'role' => 'user',
                'content' => "Passages:\n{$context}\n\nQuestion: {$question}",
            ]], [], 500);
            $this->usage->record('test', $result->inputTokens, $result->outputTokens, $this->claude->cost($result, $model));

            return ['passages' => $passages, 'answer' => $result->text(), 'error' => null];
        } catch (Throwable $e) {
            report($e);

            return ['passages' => $passages, 'answer' => null, 'error' => 'Claude could not be reached. Check the API key in .env.'];
        }
    }
}
