<?php

namespace App\Filament\Resources\Corrections;

use App\Assistant\Knowledge\Audience;
use App\Models\Correction;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Approved answers written by admins after a wrong or missing answer.
 * They rank above documents in search.
 */
class CorrectionResource extends Resource
{
    protected static ?string $model = Correction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'Knowledge';

    protected static ?string $navigationLabel = 'Corrections';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Textarea::make('question')->required()->rows(2),
                Textarea::make('answer')->label('Approved answer')->required()->rows(8),
                Select::make('audience')->options(Audience::options())->required()->native(false),
                Select::make('status')->options(['live' => 'Live', 'draft' => 'Draft'])->default('live')->required()->native(false),
            ]),
        ]);
    }

    public static function mutateCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('question')->searchable()->wrap()->limit(110),
                TextColumn::make('audience')->badge()->formatStateUsing(fn ($state) => Audience::from($state)->label()),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'live' ? 'success' : 'warning'),
                TextColumn::make('created_at')->label('Added')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('audience')->options(Audience::options())])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCorrections::route('/'),
            'create' => Pages\CreateCorrection::route('/create'),
            'edit' => Pages\EditCorrection::route('/{record}/edit'),
        ];
    }
}
