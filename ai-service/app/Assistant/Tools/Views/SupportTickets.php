<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class SupportTickets extends ViewQueryTool
{
    public function name(): string
    {
        return 'support_tickets';
    }

    public function description(): string
    {
        return 'Agent support tickets across the brokerage, by status and date.';
    }

    public function capability(): Capability
    {
        return Capability::Leads;
    }

    public function roles(): array
    {
        return [Role::Admin, Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(array_merge(self::agentParam(), self::dates(), ['status' => ['type' => 'string', 'enum' => ['open', 'processing', 'closed']]]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_tickets')->orderByDesc('created_at');
        $this->dateRange($q, $input, 'created_at');
        if (! empty($input['status'])) {
            $q->where('status', $input['status']);
        }

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · support tickets';
    }
}
