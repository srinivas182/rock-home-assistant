<?php

namespace App\Filament\Pages;

use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Usage\UsageMeter;
use App\Filament\Widgets\SpendByDay;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\UsageDaily;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Claude spend and volume: today against the cap, this month, cost per
 * answer, daily trend by channel, and who uses the assistant most.
 */
class UsageAndCost extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Assistant';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Usage and cost';

    protected string $view = 'filament.pages.usage-and-cost';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageSettings();
    }

    protected function getHeaderWidgets(): array
    {
        return [SpendByDay::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /** Figures shown in the summary cards. */
    public function summary(): array
    {
        $meter = app(UsageMeter::class);
        $cap = (float) app(SettingsRepository::class)->get('limits.daily_spend_cap_usd');
        $monthStart = now()->startOfMonth()->toDateString();
        $month = UsageDaily::query()->where('day', '>=', $monthStart);
        $monthCost = (float) (clone $month)->sum('cost_usd');
        $monthRequests = (int) (clone $month)->sum('requests');
        $answers = Message::query()->where('role', 'assistant')->where('created_at', '>=', now()->startOfMonth())->count();

        return [
            'today' => $meter->spentToday(),
            'cap' => $cap,
            'month' => $monthCost,
            'month_requests' => $monthRequests,
            'per_answer' => $answers > 0 ? $monthCost / $answers : 0,
            'projected' => $monthCost / max(1, now()->day) * now()->daysInMonth,
        ];
    }

    /** Rows for the by-channel table, this month. */
    public function byChannel(): array
    {
        return UsageDaily::query()
            ->where('day', '>=', now()->startOfMonth()->toDateString())
            ->selectRaw('channel, SUM(requests) AS requests, SUM(tokens_in) AS tokens_in, SUM(tokens_out) AS tokens_out, SUM(cost_usd) AS cost')
            ->groupBy('channel')->orderByDesc('cost')->get()->map(fn ($r) => (array) $r->getAttributes())->all();
    }

    /** People with the highest assistant cost in the last 30 days. */
    public function topUsers(): array
    {
        return Conversation::query()
            ->where('created_at', '>=', now()->subDays(30))
            ->where('channel', 'internal')
            ->selectRaw('actor_key, MAX(actor_name) AS name, MAX(role) AS role, COUNT(*) AS conversations, SUM(message_count) AS messages, SUM(cost_usd) AS cost')
            ->groupBy('actor_key')->orderByDesc('cost')->limit(10)->get()
            ->map(fn ($r) => (array) $r->getAttributes())->all();
    }
}
