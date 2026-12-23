<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class StaffAgents extends ViewQueryTool
{
    public function name(): string
    {
        return 'agents_lookup';
    }

    public function description(): string
    {
        return 'Agent directory: status, rank, plan, sponsor, team, office, join date and licence expiry. Search by name or agent id.';
    }

    public function capability(): Capability
    {
        return Capability::Agents;
    }

    public function roles(): array
    {
        return [Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(['q' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => ['Active', 'Inactive', 'Suspend', 'Block']], 'office' => ['type' => 'string']]);
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_agents')->select(['agent_id', 'agent_code', 'first_name', 'last_name', 'email', 'phone', 'status',
            'agent_rank', 'plan_id', 'sponsor_id', 'team_name', 'office_location', 'joined_at', 'license_expiry', 'total_downline']);
        if (! empty($input['q'])) {
            $term = (string) $input['q'];
            $id = ltrim(preg_replace('/\D/', '', $term), '0');
            $q->where(function ($w) use ($term, $id) {
                $w->where('first_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%');
                if ($id !== '') {
                    $w->orWhere('agent_id', $id);
                }
            });
        }
        if (! empty($input['status'])) {
            $q->where('status', $input['status']);
        }
        if (! empty($input['office'])) {
            $q->where('office_location', $input['office']);
        }

        return $q->orderBy('first_name');
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · agents';
    }
}
