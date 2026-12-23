<?php

namespace App\Filament\Resources\Leads;

use App\Assistant\Leads\LeadForwarder;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Calls booked through the website assistant. Each lead is also sent to
 * RightAlly's agent_leads (and Zapier); this list shows whether that worked.
 */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static string|UnitEnum|null $navigationGroup = 'Assistant';

    protected static ?string $navigationLabel = 'Leads';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user && ($user->canManageSettings() || array_intersect(['supportView', 'operationsView', 'marketingView'], $user->staff_permissions ?? []));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('first_name')->label('Name')->searchable(['first_name', 'last_name', 'email'])
                    ->state(fn (Lead $r) => $r->first_name.' '.$r->last_name)->description(fn (Lead $r) => $r->email),
                TextColumn::make('phone'),
                IconColumn::make('licensed')->boolean(),
                TextColumn::make('location'),
                IconColumn::make('consent')->label('Call/text consent')->boolean(),
                TextColumn::make('forward_status')->label('Sent to RightAlly')->badge()
                    ->color(fn ($state) => match ($state) { 'sent' => 'success', 'failed' => 'danger', default => 'warning' }),
                TextColumn::make('created_at')->label('Booked')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('forward_status')->label('Sent to RightAlly')->options(['sent' => 'Sent', 'failed' => 'Failed', 'pending' => 'Pending'])])
            ->recordActions([
                Action::make('retry')->label('Send again')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Lead $r) => $r->forward_status !== 'sent')
                    ->action(function (Lead $r, LeadForwarder $forwarder) {
                        $ok = $forwarder->forward($r);
                        Notification::make()->title($ok ? 'Sent to RightAlly' : 'Still failing: '.$r->forward_error)->{$ok ? 'success' : 'danger'}()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLeads::route('/')];
    }
}
