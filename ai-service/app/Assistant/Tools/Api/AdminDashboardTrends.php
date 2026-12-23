<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/dashboard/trends
 */
final class AdminDashboardTrends extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_dashboard_trends';
    }

    public function description(): string
    {
        return 'Time series of the main brokerage figures for charts and trend questions (for example how GCI or closings moved month by month).';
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
        return '/admin/dashboard/trends';
    }

    protected function parameters(): array
    {
        return ['period' => self::period(), 'granularity' => ['type' => 'string', 'enum' => ['day', 'month']]];
    }

    protected function sourceLabel(): string
    {
        return 'Admin dashboard API · trends';
    }
}
