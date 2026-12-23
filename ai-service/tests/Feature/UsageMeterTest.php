<?php

namespace Tests\Feature;

use App\Assistant\Usage\UsageMeter;
use App\Models\UsageDaily;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsageMeterTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_accumulates_in_one_row_per_day_and_channel(): void
    {
        $meter = app(UsageMeter::class);
        $meter->record('public', 100, 10, 0.25);
        $meter->record('public', 200, 20, 0.50);
        $meter->record('internal', 50, 5, 1.00);

        $this->assertSame(2, UsageDaily::query()->count());
        $row = UsageDaily::query()->where('channel', 'public')->first();
        $this->assertSame(2, (int) $row->requests);
        $this->assertSame(300, (int) $row->tokens_in);
        $this->assertEqualsWithDelta(1.75, $meter->spentToday(), 0.0001);
    }
}
