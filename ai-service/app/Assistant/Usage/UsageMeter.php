<?php

namespace App\Assistant\Usage;

use App\Assistant\Settings\SettingsRepository;
use App\Models\UsageDaily;
use Illuminate\Support\Facades\DB;

/**
 * Records Claude usage per day and channel and enforces the daily spending cap.
 */
class UsageMeter
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function spentToday(): float
    {
        return (float) UsageDaily::query()->whereDate('day', today())->sum('cost_usd');
    }

    public function capReached(): bool
    {
        $cap = (float) $this->settings->get('limits.daily_spend_cap_usd', 150);

        return $cap > 0 && $this->spentToday() >= $cap;
    }

    public function record(string $channel, int $tokensIn, int $tokensOut, float $cost): void
    {
        $day = today()->toDateString();
        DB::transaction(function () use ($day, $channel, $tokensIn, $tokensOut, $cost) {
            $row = UsageDaily::query()->lockForUpdate()->firstOrCreate(['day' => $day, 'channel' => $channel]);
            $row->increment('requests');
            $row->increment('tokens_in', $tokensIn);
            $row->increment('tokens_out', $tokensOut);
            $row->increment('cost_usd', $cost);
        });
    }
}
