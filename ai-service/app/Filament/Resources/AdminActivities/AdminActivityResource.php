<?php

namespace App\Filament\Resources\AdminActivities;

use App\Models\AdminActivity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Who signed in to the back office and what they changed.
 */
class AdminActivityResource extends Resource
{
    protected static ?string $model = AdminActivity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Back office activity';

    protected static ?int $navigationSort = 9;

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
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, g:i a')->sortable(),
                TextColumn::make('user.name')->label('Who')->placeholder('System'),
                TextColumn::make('action')->badge()->color('gray')->searchable(),
                TextColumn::make('subject_type')->label('Item')
                    ->state(fn (AdminActivity $r) => $r->subject_type ? $r->subject_type.' #'.$r->subject_id : ''),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->options(fn () => AdminActivity::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
            ])
            ->recordActions([
                Action::make('changes')->label('Changes')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalSubmitAction(false)
                    ->visible(fn (AdminActivity $r) => ! empty($r->changes))
                    ->schema([
                        TextEntry::make('changes')->state(fn (AdminActivity $r) => json_encode($r->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))->fontFamily('mono'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAdminActivities::route('/')];
    }
}
