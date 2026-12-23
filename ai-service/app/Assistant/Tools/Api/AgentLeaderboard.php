<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/agent/leaderboard
 */
final class AgentLeaderboard extends MobileApiTool
{
    public function name(): string
    {
        return 'agent_leaderboard';
    }

    public function description(): string
    {
        return 'Company leaderboard as agents see it in the portal, with the signed-in agent marked.';
    }

    public function capability(): Capability
    {
        return Capability::Agents;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/leaderboard';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['type' => ['type' => 'string', 'enum' => ['topEarners', 'topRecruiters', 'newJoinees']]]);
    }

    protected function sourceLabel(): string
    {
        return 'Agent API · leaderboard';
    }
}
