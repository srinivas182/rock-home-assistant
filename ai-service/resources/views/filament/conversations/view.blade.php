<x-filament-panels::page>
    @php
        $record = $this->record;
        $messages = $record->messages()->get();
        $calls = $record->toolCalls()->get();
        $totalMs = $messages->sum('latency_ms');
        $masked = $messages->max('masked_values') ?? 0;
    @endphp

    <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <section style="flex:2 1 520px;min-width:0" class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div style="padding:16px 20px;border-bottom:1px solid rgba(0,0,0,.06);font-size:13px;color:#5B6472">
                {{ ucfirst($record->role) }} · {{ $record->channel === 'public' ? 'website' : 'RightAlly' }} · started {{ $record->created_at->format('j M Y, g:i a') }}
                @if($record->rating) · rated <strong>{{ $record->rating }}</strong> @endif
            </div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                @foreach($messages as $m)
                    @if($m->role === 'user')
                        <div style="align-self:flex-end;max-width:78%;background:#1F4FE0;color:#fff;padding:12px 14px;border-radius:14px 14px 4px 14px;font-size:13.5px;line-height:1.5;white-space:pre-wrap">{{ $m->content }}</div>
                    @else
                        <div style="align-self:flex-start;max-width:86%;display:flex;flex-direction:column;gap:8px">
                            <div style="background:#F3F5F8;color:#1A2230;padding:14px 16px;border-radius:14px 14px 14px 4px;font-size:13.5px;line-height:1.55">{!! \Illuminate\Support\Str::markdown(e($m->content), ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
                            <div style="display:flex;flex-wrap:wrap;gap:6px">
                                @foreach(($m->sources ?? []) as $s)
                                    <span style="font-size:12px;color:#374151;border:1px solid #E1E4E9;padding:3px 9px;border-radius:6px">Source: {{ $s }}</span>
                                @endforeach
                                <span style="font-size:12px;color:#6B7482;padding:3px 0">{{ number_format(($m->latency_ms ?? 0) / 1000, 1) }} s · ${{ number_format((float) $m->cost_usd, 4) }}</span>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        </section>

        <aside style="flex:1 1 280px;max-width:380px;display:flex;flex-direction:column;gap:16px">
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding:18px;display:flex;flex-direction:column;gap:10px;font-size:13px">
                <h3 style="margin:0;font-size:14px;font-weight:600">How it was answered</h3>
                <div style="display:flex;justify-content:space-between"><span style="color:#5B6472">Tools used</span><strong>{{ $calls->where('status', 'ok')->count() }}</strong></div>
                <div style="display:flex;justify-content:space-between"><span style="color:#5B6472">Declined</span><strong>{{ $calls->where('status', 'denied')->count() }}</strong></div>
                <div style="display:flex;justify-content:space-between"><span style="color:#5B6472">Names masked before Claude</span><strong>{{ $masked }}</strong></div>
                <div style="display:flex;justify-content:space-between"><span style="color:#5B6472">Total response time</span><strong>{{ number_format($totalMs / 1000, 1) }} s</strong></div>
                <div style="display:flex;justify-content:space-between"><span style="color:#5B6472">Cost</span><strong>${{ number_format((float) $record->cost_usd, 4) }}</strong></div>
            </section>
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding:18px;display:flex;flex-direction:column;gap:10px">
                <h3 style="margin:0;font-size:14px;font-weight:600">Audit record</h3>
                @forelse($calls as $c)
                    <details style="border:1px solid #EEF0F3;border-radius:8px;padding:8px 10px;font-size:12.5px">
                        <summary style="cursor:pointer;display:flex;gap:8px;justify-content:space-between">
                            <span>{{ $c->tool }}</span>
                            <span style="color:{{ $c->status === 'ok' ? '#17663A' : ($c->status === 'denied' ? '#6B7482' : '#B4481F') }}">{{ $c->status }}{{ $c->row_count !== null ? ' · '.$c->row_count.' rows' : '' }}</span>
                        </summary>
                        <pre style="white-space:pre-wrap;word-break:break-word;font-size:11.5px;margin:8px 0 0;color:#374151">{{ json_encode($c->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                        @if($c->sql)<pre style="white-space:pre-wrap;word-break:break-word;font-size:11.5px;margin:6px 0 0;color:#374151">{{ $c->sql }}</pre>@endif
                        @if($c->error)<p style="color:#B4481F;margin:6px 0 0">{{ $c->error }}</p>@endif
                    </details>
                @empty
                    <p style="font-size:12.5px;color:#6B7482;margin:0">No tools were used.</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-filament-panels::page>
