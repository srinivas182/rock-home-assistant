<x-filament-panels::page>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        {{ $this->form }}
        <div><x-filament::button type="submit">Save changes</x-filament::button></div>
    </form>
</x-filament-panels::page>
