<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Role;

/**
 * GET {rightally}/api/mobile/v1/admin/leaderboard
 */
final class AdminLeaderboard extends MobileApiTool
{
    public function name(): string
    {
        return 'admin_leaderboard';
    }

    public function description(): string
    {
        return 'Top earners, top recruiters or newest agents across the brokerage.';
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
        return '/admin/leaderboard';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), ['type' => ['type' => 'string', 'enum' => ['topEarners', 'topRecruiters', 'newJoinees']]]);
    }

    protected function sourceLabel(): string
    {
        return 'Admin API · leaderboard';
    }
}
