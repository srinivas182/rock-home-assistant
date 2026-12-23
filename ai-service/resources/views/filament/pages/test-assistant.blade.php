<x-filament-panels::page>
    <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
        <x-filament::section style="flex:1 1 360px;min-width:0">
            <x-slot name="heading">Question</x-slot>
            <x-slot name="description">Uses the knowledge base only, never agent or brokerage data.</x-slot>
            <form wire:submit="withAnswer" style="display:flex;flex-direction:column;gap:16px">
                {{ $this->form }}
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <x-filament::button type="submit" wire:loading.attr="disabled">Show the answer</x-filament::button>
                    <x-filament::button color="gray" wire:click="passagesOnly" type="button">Passages only (free)</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <div style="flex:1 1 420px;min-width:0;display:flex;flex-direction:column;gap:16px">
            @if ($result)
                @if ($result['error'])
                    <x-filament::section><p style="color:#B4481F;margin:0">{{ $result['error'] }}</p></x-filament::section>
                @endif
                @if ($result['answer'])
                    <x-filament::section>
                        <x-slot name="heading">Answer</x-slot>
                        <div style="background:#F3F5F8;border-radius:10px;padding:14px;font-size:13.5px;line-height:1.55">{!! \Illuminate\Support\Str::markdown(e($result['answer']), ['html_input' => 'escape']) !!}</div>
                    </x-filament::section>
                @endif
                <x-filament::section>
                    <x-slot name="heading">Passages used ({{ count($result['passages']) }})</x-slot>
                    @forelse ($result['passages'] as $p)
                        <div style="border:1px solid #EEF0F3;border-radius:8px;padding:10px 12px;margin-bottom:8px;font-size:12.5px">
                            <div style="font-weight:600">{{ $p['title'] }}{{ $p['page'] ? ' · page '.$p['page'] : '' }}{{ $p['heading'] ? ' · '.$p['heading'] : '' }}</div>
                            <div style="color:#4B5563;margin-top:4px">{{ \Illuminate\Support\Str::limit($p['content'], 320) }}</div>
                        </div>
                    @empty
                        <p style="color:#6B7482;margin:0">Nothing in the knowledge base matches. Add an FAQ or upload a document.</p>
                    @endforelse
                </x-filament::section>
            @else
                <x-filament::section>
                    <p style="color:#6B7482;margin:0">Ask a question to see what each audience would get.</p>
                </x-filament::section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
