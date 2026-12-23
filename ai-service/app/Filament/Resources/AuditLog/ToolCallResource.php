<?php

namespace App\Filament\Resources\AuditLog;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\ToolCall;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Forms\Components\DatePicker;
use UnitEnum;

/**
 * Every tool the assistant ran: who, what, the exact query, rows returned,
 * and whether it was allowed. Read-only; admins only.
 */
class ToolCallResource extends Resource
{
    protected static ?string $model = ToolCall::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Assistant';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $modelLabel = 'tool call';

    protected static ?string $slug = 'audit-log';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->canManageSettings();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('conversation:id,actor_name,role,channel'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M, g:i a')->sortable(),
                TextColumn::make('conversation.actor_name')->label('Person')
                    ->state(fn (ToolCall $r) => $r->conversation?->channel === 'public' ? 'Website visitor' : ($r->conversation?->actor_name ?? '–'))
                    ->description(fn (ToolCall $r) => ucfirst((string) $r->conversation?->role)),
                TextColumn::make('tool')->searchable()->fontFamily('mono'),
                TextColumn::make('capability')->label('Area')->badge()->color('gray'),
                TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) { 'ok' => 'success', 'denied' => 'gray', default => 'danger' }),
                TextColumn::make('row_count')->label('Rows')->alignEnd(),
                TextColumn::make('duration_ms')->label('Time')->formatStateUsing(fn ($s) => $s === null ? '' : number_format($s / 1000, 2).' s')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['ok' => 'Allowed', 'denied' => 'Declined', 'error' => 'Error']),
                SelectFilter::make('tool')->options(fn () => ToolCall::query()->distinct()->orderBy('tool')->pluck('tool', 'tool')->all()),
                Filter::make('sql')->label('Open questions only')->query(fn (Builder $query) => $query->where('tool', 'run_read_only_query')),
                Filter::make('date')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('details')->label('Details')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (ToolCall $r) => $r->tool)
                    ->modalSubmitAction(false)
                    ->schema([
                        TextEntry::make('input')->label('Input')->state(fn (ToolCall $r) => json_encode($r->input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))->fontFamily('mono'),
                        TextEntry::make('sql')->label('Query run')->fontFamily('mono')->placeholder('No query'),
                        TextEntry::make('error')->placeholder('None')->color('danger'),
                    ]),
                Action::make('conversation')->label('Conversation')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')
                    ->url(fn (ToolCall $r) => ConversationResource::getUrl('view', ['record' => $r->conversation_id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListToolCalls::route('/')];
    }
}
