<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/dashboard/kpis
 */
final class AdminDashboardKpis extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_dashboard_kpis';
    }

    public function description(): string
    {
        return 'Brokerage-wide dashboard figures for a period, exactly as on the admin dashboard: revenue share, primary commission, units closed, brokerage GCI, net income, cap paid, subscription income, active agents and more, with the previous period for comparison.';
    }

    public function capability(): Capability
    {
        return Capability::Dashboard;
    }

    public function roles(): array
    {
        return [Role::Admin];
    }

    protected function path(array $input): string
    {
        return '/admin/dashboard/kpis';
    }

    protected function parameters(): array
    {
        return ['period' => self::period()];
    }

    protected function sourceLabel(): string
    {
        return 'Admin dashboard API · KPIs';
    }
}
