<?php

namespace App\Filament\Resources\Faqs;

use App\Assistant\Knowledge\Audience;
use App\Models\Faq;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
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
 * Short question-and-answer entries the assistant can quote.
 */
class FaqResource extends Resource
{
    protected static ?string $model = Faq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Knowledge';

    protected static ?string $navigationLabel = 'FAQs';

    protected static ?string $modelLabel = 'FAQ';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                Textarea::make('question')->required()->rows(2)->maxLength(1000),
                Textarea::make('answer')->required()->rows(8)->maxLength(20000)
                    ->helperText('Write it as you want the assistant to say it. Plain text; short paragraphs and bullet lines with "-" work well.'),
                Select::make('audience')->options(Audience::options())->required()->default('agents')->native(false)
                    ->helperText('Public answers can appear on the website.'),
                Select::make('status')->options(['live' => 'Live', 'draft' => 'Draft'])->default('live')->required()->native(false),
            ])->columns(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('question')->searchable()->wrap()->limit(110),
                TextColumn::make('audience')->badge()->color(fn ($state) => match ($state) {
                    'public' => 'success', 'agents' => 'primary', default => 'gray'
                })->formatStateUsing(fn ($state) => Audience::from($state)->label()),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'live' ? 'success' : 'warning'),
                TextColumn::make('used_count')->label('Used')->numeric()->sortable()->alignEnd(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('audience')->options(Audience::options()),
                SelectFilter::make('status')->options(['live' => 'Live', 'draft' => 'Draft']),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFaqs::route('/'),
            'create' => Pages\CreateFaq::route('/create'),
            'edit' => Pages\EditFaq::route('/{record}/edit'),
        ];
    }
}
