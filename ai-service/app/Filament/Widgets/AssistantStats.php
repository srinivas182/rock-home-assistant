<?php

namespace App\Filament\Widgets;

use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Usage\UsageMeter;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Overview figures for the last 7 days.
 */
class AssistantStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $since = now()->subDays(7);
        $before = now()->subDays(14);

        $answered = Message::query()->where('role', 'assistant')->where('created_at', '>=', $since)->count();
        $previous = Message::query()->where('role', 'assistant')->whereBetween('created_at', [$before, $since])->count();
        $change = $previous > 0 ? round(($answered - $previous) / $previous * 100) : null;

        $conversations = Conversation::query()->where('created_at', '>=', $since);
        $total = (clone $conversations)->count();
        $needHelp = (clone $conversations)->where(fn ($q) => $q->where('rating', 'unhelpful')->orWhere('had_no_answer', true))->count();
        $resolved = $total > 0 ? round(($total - $needHelp) / $total * 100) : null;
        $unhelpful = (clone $conversations)->where('rating', 'unhelpful')->count();

        $leads = Lead::query()->where('created_at', '>=', $since);
        $leadCount = (clone $leads)->count();
        $licensed = (clone $leads)->where('licensed', true)->count();

        $spent = app(UsageMeter::class)->spentToday();
        $cap = (float) app(SettingsRepository::class)->get('limits.daily_spend_cap_usd');

        return [
            Stat::make('Questions answered', number_format($answered))
                ->description($change === null ? 'Last 7 days' : ($change >= 0 ? '+' : '').$change.'% vs previous 7 days')
                ->color($change !== null && $change < 0 ? 'warning' : 'success'),
            Stat::make('Resolved without a human', $resolved === null ? '–' : $resolved.'%')
                ->description($unhelpful.' marked unhelpful'),
            Stat::make('Calls booked from website', number_format($leadCount))
                ->description($licensed.' licensed agents')->color('success'),
            Stat::make('Claude spend today', '$'.number_format($spent, 2))
                ->description('of $'.number_format($cap, 0).' cap ('.($cap > 0 ? round($spent / $cap * 100) : 0).'%)')
                ->color($cap > 0 && $spent / $cap > 0.8 ? 'danger' : 'primary'),
        ];
    }
}
