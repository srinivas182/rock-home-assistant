<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/agent/dashboard/kpis
 */
final class AgentDashboardKpis extends MobileApiTool
{
    public function name(): string
    {
        return 'agent_dashboard_kpis';
    }

    public function description(): string
    {
        return "The signed-in agent's own dashboard figures for a period: earnings, revenue share, units closed, cap progress and team counts, as shown on their dashboard.";
    }

    public function capability(): Capability
    {
        return Capability::Dashboard;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/dashboard/kpis';
    }

    protected function parameters(): array
    {
        return ['period' => self::period()];
    }

    protected function sourceLabel(): string
    {
        return 'Agent dashboard API · KPIs';
    }
}
