<?php

namespace App\Filament\Widgets;

use App\Models\Message;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

/**
 * Questions per day for 14 days, stacked by audience.
 */
class QuestionsByAudience extends ChartWidget
{
    protected ?string $heading = 'Questions by audience, last 14 days';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 2;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $start = now()->subDays(13)->startOfDay();
        $dayExpr = DB::getDriverName() === 'sqlite' ? "date(messages.created_at)" : 'DATE(messages.created_at)';
        $rows = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('messages.role', 'user')
            ->where('messages.created_at', '>=', $start)
            ->selectRaw("{$dayExpr} as day, conversations.role as role, count(*) as n")
            ->groupBy('day', 'role')
            ->get();

        $days = collect(range(0, 13))->map(fn ($i) => $start->copy()->addDays($i)->toDateString());
        $series = ['agent' => 'Agents', 'admin_staff' => 'Admin and staff', 'visitor' => 'Website'];
        $colors = ['agent' => '#1F4FE0', 'admin_staff' => '#7CA0FF', 'visitor' => '#F2A93B'];
        $data = array_fill_keys(array_keys($series), array_fill_keys($days->all(), 0));
        foreach ($rows as $r) {
            $key = in_array($r->role, ['admin', 'staff'], true) ? 'admin_staff' : $r->role;
            if (isset($data[$key][$r->day])) {
                $data[$key][$r->day] += (int) $r->n;
            }
        }

        return [
            'datasets' => collect($series)->map(fn ($label, $key) => [
                'label' => $label,
                'data' => array_values($data[$key]),
                'backgroundColor' => $colors[$key],
                'borderRadius' => 3,
                'stack' => 'q',
            ])->values()->all(),
            'labels' => $days->map(fn ($d) => date('j M', strtotime($d)))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'top', 'align' => 'end']],
            'scales' => ['x' => ['stacked' => true, 'grid' => ['display' => false]], 'y' => ['stacked' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
