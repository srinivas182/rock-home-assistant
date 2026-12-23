<x-filament-panels::page>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <x-filament::section>
            <x-slot name="heading">Question areas by role</x-slot>
            <x-slot name="description">Agents only ever see their own data and their downline. The server applies these limits before any data is read.</x-slot>
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:separate;border-spacing:0;font-size:13px">
                    <thead>
                        <tr>
                            <th scope="col" style="text-align:left;padding:10px 12px;font-weight:500;color:#5B6472;border-bottom:1px solid #E6E8EC;min-width:220px">Question area</th>
                            @foreach($this->columns() as $subject => $label)
                                <th scope="col" style="text-align:center;padding:10px 8px;font-weight:500;color:#5B6472;border-bottom:1px solid #E6E8EC;white-space:nowrap">{{ $label }}</th>
                            @endforeach
                            <th scope="col" style="text-align:left;padding:10px 12px;font-weight:500;color:#5B6472;border-bottom:1px solid #E6E8EC">Agents</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($this->capabilities() as $cap)
                            <tr>
                                <th scope="row" style="text-align:left;padding:12px;font-weight:400;border-bottom:1px solid #EEF0F3">
                                    <div style="font-weight:500">{{ $cap->label() }}</div>
                                    <div style="font-size:12px;color:#6B7482">{{ $cap->description() }}</div>
                                </th>
                                @foreach($this->columns() as $subject => $label)
                                    <td style="text-align:center;padding:12px 8px;border-bottom:1px solid #EEF0F3">
                                        <x-filament::input.checkbox wire:model="rules.{{ $subject }}.{{ $cap->value }}" aria-label="{{ $cap->label() }}, {{ $label }}" />
                                    </td>
                                @endforeach
                                <td style="padding:12px;border-bottom:1px solid #EEF0F3;color:#5B6472;font-size:12.5px">{{ $this->agentScope()[$cap->value] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">What agents see of their downline</x-slot>
            <div style="display:flex;flex-direction:column;gap:14px;font-size:13.5px">
                <label style="display:flex;gap:12px;align-items:flex-start">
                    <x-filament::input.checkbox wire:model="downlineAllLevels" />
                    <span><strong>Agents at every level</strong><br><span style="color:#5B6472;font-size:12.5px">Off limits agents to their direct recruits.</span></span>
                </label>
                <label style="display:flex;gap:12px;align-items:flex-start">
                    <x-filament::input.checkbox wire:model="downlineEarnings" />
                    <span><strong>Each downline agent's total earnings</strong><br><span style="color:#5B6472;font-size:12.5px">Matches what the RightAlly portal shows today.</span></span>
                </label>
                <p style="color:#5B6472;font-size:12.5px;margin:0">Hide-recruiter and sponsor visibility settings in RightAlly are always respected.</p>
            </div>
        </x-filament::section>

        <div><x-filament::button type="submit">Save changes</x-filament::button></div>
    </form>
</x-filament-panels::page>
