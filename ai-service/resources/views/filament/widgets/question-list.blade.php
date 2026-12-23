<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">{{ $heading }}</x-slot>
        @if ($action)
            <x-slot name="afterHeader">
                <x-filament::link :href="$action['url']" size="sm">{{ $action['label'] }}</x-filament::link>
            </x-slot>
        @endif
        @forelse ($rows as $row)
            <div style="display:flex;align-items:center;gap:12px;padding:8px 0;{{ $loop->first ? '' : 'border-top:1px solid #EEF0F3;' }}font-size:13px">
                <span style="flex:1;min-width:0">{{ $row['question'] }}</span>
                <span style="font-size:11.5px;color:#5B6472;background:#F3F5F8;border-radius:999px;padding:2px 8px">{{ $row['audience'] }}</span>
                <span style="font-variant-numeric:tabular-nums;font-weight:600;width:28px;text-align:right">{{ $row['count'] }}</span>
            </div>
        @empty
            <p style="color:#6B7482;font-size:13px;margin:0">{{ $empty }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
