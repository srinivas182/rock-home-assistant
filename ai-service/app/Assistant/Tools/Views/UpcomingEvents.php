<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class UpcomingEvents extends ViewQueryTool
{
    public function name(): string
    {
        return 'upcoming_events';
    }

    public function description(): string
    {
        return 'Upcoming office events, trainings and meetings with dates, mode and location.';
    }

    public function capability(): Capability
    {
        return Capability::Knowledge;
    }

    public function roles(): array
    {
        return self::internalRoles();
    }

    public function inputSchema(): array
    {
        return self::schema(['office' => ['type' => 'string']]);
    }

    protected function query(Actor $actor, array $input): Builder
    {
        $q = $this->view('ai_v_events')->where('end_date', '>=', now()->toDateString())->orderBy('start_date');
        if (! empty($input['office'])) {
            $q->where('office_location', $input['office']);
        }

        return $q;
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · events';
    }
}
