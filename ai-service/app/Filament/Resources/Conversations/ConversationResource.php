<?php

namespace App\Filament\Resources\Conversations;

use App\Models\Conversation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Every chat, with the data used to answer it and what it cost.
 * Admins only: conversations can contain any figure an admin asked about.
 */
class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Assistant';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->canManageSettings();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Conversation::query()->where('review_status', 'open')
            ->where(fn ($q) => $q->where('rating', 'unhelpful')->orWhere('had_no_answer', true))->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                TextColumn::make('actor_name')->label('Person')->searchable()
                    ->state(fn (Conversation $r) => $r->channel === 'public' ? 'Website visitor' : ($r->actor_name ?: $r->actor_key))
                    ->description(fn (Conversation $r) => ucfirst($r->role)),
                TextColumn::make('title')->label('First question')->searchable()->wrap()->limit(90),
                TextColumn::make('flags')->label('Needs attention')->badge()
                    ->state(fn (Conversation $r) => array_values(array_filter([
                        $r->rating === 'unhelpful' ? 'Unhelpful' : null,
                        $r->had_no_answer ? 'No answer' : null,
                        $r->had_denial ? 'Declined' : null,
                        $r->rating === 'helpful' ? 'Helpful' : null,
                    ])))
                    ->color(fn ($state) => match ($state) { 'Unhelpful', 'No answer' => 'danger', 'Declined' => 'gray', 'Helpful' => 'success', default => 'gray' }),
                TextColumn::make('message_count')->label('Messages')->alignEnd(),
                TextColumn::make('cost_usd')->label('Cost')->money('USD', 3)->alignEnd()->sortable(),
                TextColumn::make('review_status')->label('Review')->badge()->color(fn ($state) => $state === 'reviewed' ? 'success' : 'warning'),
                TextColumn::make('last_message_at')->label('Last message')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('channel')->options(['internal' => 'Internal', 'public' => 'Website']),
                SelectFilter::make('role')->options(['admin' => 'Admin', 'staff' => 'Staff', 'agent' => 'Agent', 'visitor' => 'Website visitor']),
                Filter::make('unhelpful')->label('Marked unhelpful')->query(fn (Builder $q) => $q->where('rating', 'unhelpful')),
                Filter::make('no_answer')->label('No answer found')->query(fn (Builder $q) => $q->where('had_no_answer', true)),
                Filter::make('open')->label('Not yet reviewed')->query(fn (Builder $q) => $q->where('review_status', 'open'))->default(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('reviewed')->label('Mark reviewed')->icon(Heroicon::OutlinedCheck)->color('gray')
                    ->visible(fn (Conversation $r) => $r->review_status === 'open')
                    ->action(fn (Conversation $r) => $r->update(['review_status' => 'reviewed'])),
            ])
            ->toolbarActions([
                BulkAction::make('markReviewed')->label('Mark reviewed')
                    ->action(fn (Collection $records) => $records->each->update(['review_status' => 'reviewed'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConversations::route('/'),
            'view' => Pages\ViewConversation::route('/{record}'),
        ];
    }
}
