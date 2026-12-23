<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/agents
 */
final class AdminAgents extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_agents';
    }

    public function description(): string
    {
        return "Search and list agents: status, plan, sponsor, join date, downline counts, licence details. Use agentId to list one agent's direct recruits.";
    }

    public function capability(): Capability
    {
        return Capability::Agents;
    }

    public function roles(): array
    {
        return [Role::Admin];
    }

    protected function path(array $input): string
    {
        return '/admin/agents';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['status' => ['type' => 'string', 'enum' => ['active', 'inactive', 'not_with_company', 'all']], 'q' => ['type' => 'string', 'description' => 'Name, email, phone or agent id such as RA000057'], 'recruiterManaged' => ['type' => 'boolean'], 'agentId' => ['type' => 'string', 'description' => 'List only the direct downline of this agent']]);
    }

    protected function sourceLabel(): string
    {
        return 'Admin API · agent directory';
    }
}
