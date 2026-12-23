<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class PlansAndFees extends ViewQueryTool
{
    public function name(): string
    {
        return 'plans_and_fees';
    }

    public function description(): string
    {
        return 'Membership plans with joining fee, monthly fee, cap amount, transaction fee and post-cap fee.';
    }

    public function capability(): Capability
    {
        return Capability::Knowledge;
    }

    public function roles(): array
    {
        return self::internalRoles();
    }

    public function inputSchema(): array
    {
        return self::schema([]);
    }

    protected function query(Actor $actor, array $input): Builder
    {
        return $this->view('ai_v_plans')->orderBy('plan_id');
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · plans';
    }
}
