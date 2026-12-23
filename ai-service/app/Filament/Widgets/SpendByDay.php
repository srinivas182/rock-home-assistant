<?php

namespace App\Filament\Widgets;

use App\Models\UsageDaily;
use Filament\Widgets\ChartWidget;

/**
 * Claude spend per day for 30 days, one line per channel.
 * Shown on the Usage and cost page only.
 */
class SpendByDay extends ChartWidget
{
    protected ?string $heading = 'Claude spend per day, last 30 days (US$)';

    protected static bool $isDiscovered = false;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $start = now()->subDays(29)->startOfDay();
        $days = collect(range(0, 29))->map(fn ($i) => $start->copy()->addDays($i)->toDateString());
        $rows = UsageDaily::query()->where('day', '>=', $start->toDateString())->get(['day', 'channel', 'cost_usd']);

        $series = ['internal' => ['Internal', '#1F4FE0'], 'public' => ['Website', '#F2A93B']];
        $datasets = [];
        foreach ($series as $channel => [$label, $color]) {
            $byDay = $rows->where('channel', $channel)->mapWithKeys(fn ($r) => [substr((string) $r->day, 0, 10) => (float) $r->cost_usd]);
            $datasets[] = [
                'label' => $label,
                'data' => $days->map(fn ($d) => round($byDay[$d] ?? 0, 2))->all(),
                'borderColor' => $color,
                'backgroundColor' => $color,
                'tension' => 0.25,
                'pointRadius' => 0,
            ];
        }

        return ['datasets' => $datasets, 'labels' => $days->map(fn ($d) => date('j M', strtotime($d)))->all()];
    }
}
