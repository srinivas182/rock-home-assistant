<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class LicenceExpiry extends ViewQueryTool
{
    public function name(): string
    {
        return 'licence_expiry';
    }

    public function description(): string
    {
        return 'Active agents whose real estate licence expires within the next N days (default 60), soonest first.';
    }

    public function capability(): Capability
    {
        return Capability::Agents;
    }

    public function roles(): array
    {
        return [Role::Admin, Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(['days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 365]]);
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $days = max(1, min(365, (int) ($input['days'] ?? 60)));

        return $this->view('ai_v_agents')
            ->select(['agent_code', 'first_name', 'last_name', 'office_location', 'license_expiry', 'status'])
            ->where('status', 'Active')
            ->whereNotNull('license_expiry')
            ->whereBetween('license_expiry', [now()->toDateString(), now()->addDays($days)->toDateString()])
            ->orderBy('license_expiry');
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · licence expiry';
    }
}
