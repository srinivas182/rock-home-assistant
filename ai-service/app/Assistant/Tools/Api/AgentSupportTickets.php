<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/agent/support/tickets
 */
final class AgentSupportTickets extends MobileApiTool
{
    public function name(): string
    {
        return 'agent_support_tickets';
    }

    public function description(): string
    {
        return "The signed-in agent's own support tickets and their status.";
    }

    public function capability(): Capability
    {
        return Capability::Leads;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/support/tickets';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['status' => ['type' => 'string', 'enum' => ['open', 'processing', 'closed']], 'q' => ['type' => 'string']]);
    }

    protected function sourceLabel(): string
    {
        return 'Agent support API · tickets';
    }
}
