<?php

namespace App\Assistant\Tools\Knowledge;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Knowledge\Audience;
use App\Assistant\Knowledge\KnowledgeSearch;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolResult;

/**
 * Searches HomeRock's approved documents, FAQs and corrections, limited to
 * what this person's audience may read (visitors: public only).
 */
final class SearchKnowledge implements Tool
{
    public function __construct(private readonly KnowledgeSearch $search) {}

    public function name(): string
    {
        return 'search_knowledge';
    }

    public function description(): string
    {
        return "Search HomeRock's approved documents, FAQs and corrected answers: plans and fees, revenue share rules, "
            .'caps, how to submit a transaction, policies, offices. Use for any "how does / what is / can I" question about HomeRock.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) ['query' => ['type' => 'string', 'description' => 'The question in plain words']],
            'required' => ['query'],
            'additionalProperties' => false,
        ];
    }

    public function capability(): Capability
    {
        return Capability::Knowledge;
    }

    public function roles(): array
    {
        return [Role::Admin, Role::Staff, Role::Agent, Role::Visitor];
    }

    public function run(Actor $actor, array $input): ToolResult
    {
        $query = trim((string) ($input['query'] ?? ''));
        if ($query === '') {
            return ToolResult::error('Empty query.', 'Knowledge base');
        }
        $results = $this->search->search($query, Audience::readableBy($actor->role), (int) config('assistant.knowledge.top_k', 6));
        $this->search->recordUse($results);

        $passages = array_map(fn ($r) => [
            'title' => $r['title'],
            'page' => $r['page'],
            'section' => $r['heading'],
            'text' => $r['content'],
            'relevance' => $r['score'],
        ], $results);

        return new ToolResult(
            data: ['passages' => $passages, 'found' => count($passages)],
            source: $passages === [] ? 'Knowledge base · no match' : 'Knowledge base · '.implode(', ', array_unique(array_column($passages, 'title'))),
            rowCount: count($passages),
        );
    }
}
