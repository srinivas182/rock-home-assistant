<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/transactions
 */
final class AdminTransactions extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_transactions';
    }

    public function description(): string
    {
        return 'Closed transactions across the brokerage with prices, sides, fees and status. Omit dates for all time.';
    }

    public function capability(): Capability
    {
        return Capability::Transactions;
    }

    public function roles(): array
    {
        return [Role::Admin];
    }

    protected function path(array $input): string
    {
        return '/admin/transactions';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['from' => self::date('Start'), 'to' => self::date('End'), 'country' => ['type' => 'string'], 'state' => ['type' => 'string'], 'q' => ['type' => 'string', 'description' => 'Order id, agent, buyer or seller, or address']]);
    }

    protected function sourceLabel(): string
    {
        return 'Admin API · transactions';
    }
}
