<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class StaffEarnings extends ViewQueryTool
{
    public function name(): string
    {
        return 'earnings_lookup';
    }

    public function description(): string
    {
        return 'Earnings lines (commission, revenue share by level, bonuses) with status. Filter by date, agent, type or status.';
    }

    public function capability(): Capability
    {
        return Capability::Earnings;
    }

    public function roles(): array
    {
        return [Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(array_merge(self::agentParam(), self::dates(), ['earning_type' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => ['Paid', 'Pending', 'Hold']]]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_earnings')->orderByDesc('earned_at');
        $this->dateRange($q, $input, 'earned_at');
        if (! empty($input['earning_type'])) {
            $q->where('earning_type', $input['earning_type']);
        }
        if (! empty($input['status'])) {
            $q->where('status', $input['status']);
        }

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · earnings';
    }
}
