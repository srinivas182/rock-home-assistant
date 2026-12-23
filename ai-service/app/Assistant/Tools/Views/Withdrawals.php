<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class Withdrawals extends ViewQueryTool
{
    public function name(): string
    {
        return 'withdrawals_list';
    }

    public function description(): string
    {
        return 'Payout and withdrawal requests with amount, charges, net paid, status and paid date.';
    }

    public function capability(): Capability
    {
        return Capability::Payouts;
    }

    public function roles(): array
    {
        return self::internalRoles();
    }

    public function inputSchema(): array
    {
        return self::schema(array_merge(self::agentParam(), self::dates(), ['status' => ['type' => 'string', 'enum' => ['Paid', 'Un-Paid', 'Hold', 'Failed']]]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_withdrawals')->orderByDesc('requested_at');
        $this->dateRange($q, $input, 'requested_at');
        if (! empty($input['status'])) {
            $q->where('status', $input['status']);
        }

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · withdrawals';
    }
}
