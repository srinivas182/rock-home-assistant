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
        return (float) UsageDaily::query()->where('day', today()->toDateString())->sum('cost_usd');
    }

    public function capReached(): bool
    {
        $cap = (float) $this->settings->get('limits.daily_spend_cap_usd', 150);

        return $cap > 0 && $this->spentToday() >= $cap;
    }

    public function record(string $channel, int $tokensIn, int $tokensOut, float $cost): void
    {
        // One atomic upsert per question: safe under concurrent requests.
        DB::table('usage_daily')->upsert(
            [['day' => today()->toDateString(), 'channel' => $channel, 'requests' => 1,
                'tokens_in' => $tokensIn, 'tokens_out' => $tokensOut, 'cost_usd' => $cost]],
            ['day', 'channel'],
            [
                'requests' => DB::raw('usage_daily.requests + 1'),
                'tokens_in' => DB::raw('usage_daily.tokens_in + '.(int) $tokensIn),
                'tokens_out' => DB::raw('usage_daily.tokens_out + '.(int) $tokensOut),
                'cost_usd' => DB::raw('usage_daily.cost_usd + '.number_format($cost, 5, '.', '')),
            ]
        );
    }
}
