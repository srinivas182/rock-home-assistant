<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/agents/trends
 */
final class AdminAgentTrends extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_agent_trends';
    }

    public function description(): string
    {
        return 'Agent growth over time: new direct referrals and total downline counts by day or month.';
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
        return '/admin/agents/trends';
    }

    protected function parameters(): array
    {
        return ['period' => self::period(), 'granularity' => ['type' => 'string', 'enum' => ['day', 'month']], 'metric' => ['type' => 'string', 'enum' => ['direct_referral_count', 'total_downline_count']]];
    }

    protected function sourceLabel(): string
    {
        return 'Admin API · agent growth trends';
    }
}
