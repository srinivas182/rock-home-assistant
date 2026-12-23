<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Database\Query\Builder;

final class RecruitingLeads extends ViewQueryTool
{
    public function name(): string
    {
        return 'recruiting_leads';
    }

    public function description(): string
    {
        return 'Website recruiting leads with status (new, contacted, converted, discarded), licence and location.';
    }

    public function capability(): Capability
    {
        return Capability::Leads;
    }

    public function roles(): array
    {
        return [Role::Admin, Role::Staff];
    }

    public function inputSchema(): array
    {
        return self::schema(array_merge(self::dates(), ['status' => ['type' => 'string', 'enum' => ['new', 'contacted', 'converted', 'discarded']], 'source' => ['type' => 'string']]));
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_leads')->orderByDesc('created_at');
        $this->dateRange($q, $input, 'created_at');
        foreach (['status', 'source'] as $f) {
            if (! empty($input[$f])) {
                $q->where($f, $input[$f]);
            }
        }

        return $q;
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · recruiting leads';
    }
}
