<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class Deductions extends ViewQueryTool
{
    public function name(): string
    {
        return 'deductions_list';
    }

    public function description(): string
    {
        return "Deductions taken from an agent's transactions (fees, monthly fee deductions and similar), by date range.";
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
        return self::schema(array_merge(self::agentParam(), self::dates()));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_deductions')->orderByDesc('created_at');
        $this->dateRange($q, $input, 'created_at');

        return $this->scope($q, $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · deductions';
    }
}
