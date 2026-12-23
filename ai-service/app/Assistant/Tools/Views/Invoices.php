<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class Invoices extends ViewQueryTool
{
    public function name(): string
    {
        return 'subscription_invoices';
    }

    public function description(): string
    {
        return 'Monthly fee and subscription invoices: number, amount due, status, billing period and paid date.';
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
        return self::schema(array_merge(self::agentParam(), self::dates(), ['status' => ['type' => 'string']]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_invoices')->orderByDesc('invoice_date');
        $this->dateRange($q, $input, 'invoice_date');
        if (! empty($input['status'])) {
            $q->where('status', $input['status']);
        }

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · invoices';
    }
}
