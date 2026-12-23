<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/earnings
 */
final class AdminEarnings extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_earnings';
    }

    public function description(): string
    {
        return 'Commission, revenue share and bonus earnings across all agents for a date range, with totals.';
    }

    public function capability(): Capability
    {
        return Capability::Earnings;
    }

    public function roles(): array
    {
        return [Role::Admin];
    }

    protected function path(array $input): string
    {
        return '/admin/earnings';
    }

    protected function parameters(): array
    {
        return ['from' => self::date('Start'), 'to' => self::date('End'), 'q' => ['type' => 'string', 'description' => 'Earning id, reference, type or member name']];
    }

    protected function sourceLabel(): string
    {
        return 'Admin API · earnings';
    }
}
