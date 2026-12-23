<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/agent/transactions
 */
final class AgentTransactions extends MobileApiTool
{
    public function name(): string
    {
        return 'agent_transactions';
    }

    public function description(): string
    {
        return "The signed-in agent's own closed transactions. Never another agent's.";
    }

    public function capability(): Capability
    {
        return Capability::Transactions;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/transactions';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['from' => self::date('Start'), 'to' => self::date('End'), 'q' => ['type' => 'string']]);
    }

    protected function sourceLabel(): string
    {
        return 'Agent transactions API';
    }
}
