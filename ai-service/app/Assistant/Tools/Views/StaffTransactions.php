<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class StaffTransactions extends ViewQueryTool
{
    public function name(): string
    {
        return 'transactions_lookup';
    }

    public function description(): string
    {
        return 'Closed transactions with price, gross commission, sides, city and state. Filter by date, agent, state or city.';
    }

    public function capability(): Capability
    {
        return Capability::Transactions;
    }

    public function roles(): array
    {
        return [Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(array_merge(self::agentParam(), self::dates(), ['state' => ['type' => 'string'], 'city' => ['type' => 'string']]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_transactions')
            ->select(['order_code', 'agent_id', 'closing_date', 'property_price', 'gross_commission', 'transaction_type',
                'listing_side', 'selling_side', 'city', 'state', 'status', 'payout_status'])
            ->orderByDesc('closing_date');
        $this->dateRange($q, $input, 'closing_date');
        foreach (['state', 'city'] as $f) {
            if (! empty($input[$f])) {
                $q->where($f, $input[$f]);
            }
        }

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · transactions';
    }
}
