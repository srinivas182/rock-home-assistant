<x-filament-panels::page>
    @php($s = $this->summary())
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px">
        @foreach ([
            ['Spend today', '$'.number_format($s['today'], 2), 'of $'.number_format($s['cap'], 0).' daily cap'],
            ['This month', '$'.number_format($s['month'], 2), number_format($s['month_requests']).' questions'],
            ['Average per answer', '$'.number_format($s['per_answer'], 3), 'this month'],
            ['Projected this month', '$'.number_format($s['projected'], 0), 'at the current pace'],
        ] as [$label, $value, $hint])
            <x-filament::section>
                <div style="font-size:13px;color:#5B6472">{{ $label }}</div>
                <div style="font-size:26px;font-weight:600;letter-spacing:-.02em;margin-top:4px">{{ $value }}</div>
                <div style="font-size:12.5px;color:#5B6472;margin-top:2px">{{ $hint }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:16px">
        <x-filament::section style="flex:1 1 360px;min-width:0">
            <x-slot name="heading">By channel, this month</x-slot>
            <table style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="color:#5B6472;text-align:left"><th style="padding:6px 0;font-weight:500">Channel</th><th style="text-align:right;font-weight:500">Questions</th><th style="text-align:right;font-weight:500">Tokens in / out</th><th style="text-align:right;font-weight:500">Cost</th></tr></thead>
                <tbody>
                @forelse ($this->byChannel() as $row)
                    <tr style="border-top:1px solid #EEF0F3">
                        <td style="padding:8px 0">{{ ['internal' => 'Internal', 'public' => 'Website', 'test' => 'Back office tests'][$row['channel']] ?? $row['channel'] }}</td>
                        <td style="text-align:right">{{ number_format($row['requests']) }}</td>
                        <td style="text-align:right">{{ number_format($row['tokens_in']) }} / {{ number_format($row['tokens_out']) }}</td>
                        <td style="text-align:right">${{ number_format($row['cost'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="padding:10px 0;color:#6B7482">No usage yet this month.</td></tr>
                @endforelse
                </tbody>
            </table>
        </x-filament::section>

        <x-filament::section style="flex:1 1 420px;min-width:0">
            <x-slot name="heading">Highest use, last 30 days</x-slot>
            <table style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="color:#5B6472;text-align:left"><th style="padding:6px 0;font-weight:500">Person</th><th style="font-weight:500">Role</th><th style="text-align:right;font-weight:500">Messages</th><th style="text-align:right;font-weight:500">Cost</th></tr></thead>
                <tbody>
                @forelse ($this->topUsers() as $row)
                    <tr style="border-top:1px solid #EEF0F3">
                        <td style="padding:8px 0">{{ $row['name'] ?: $row['actor_key'] }}</td>
                        <td>{{ ucfirst($row['role']) }}</td>
                        <td style="text-align:right">{{ number_format($row['messages']) }}</td>
                        <td style="text-align:right">${{ number_format($row['cost'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="padding:10px 0;color:#6B7482">No conversations yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
