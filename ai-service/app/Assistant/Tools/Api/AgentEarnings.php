<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/agent/earnings
 */
final class AgentEarnings extends MobileApiTool
{
    public function name(): string
    {
        return 'agent_earnings';
    }

    public function description(): string
    {
        return "The signed-in agent's own earnings lines (commission, revenue share by level, bonuses) for a date range, with totals.";
    }

    public function capability(): Capability
    {
        return Capability::Earnings;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/earnings';
    }

    protected function parameters(): array
    {
        return ['from' => self::date('Start'), 'to' => self::date('End'), 'type' => ['type' => 'string', 'description' => 'Earning type filter'], 'q' => ['type' => 'string']];
    }

    protected function sourceLabel(): string
    {
        return 'Agent earnings API';
    }
}
