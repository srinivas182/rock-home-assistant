<?php

namespace App\Filament\Resources\Documents;

use App\Assistant\Knowledge\Audience;
use App\Assistant\Knowledge\TextExtractor;
use App\Jobs\IndexKnowledgeSource;
use App\Models\Document;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Uploaded PDF and Word documents: who may see them, draft or live, review
 * dates and scheduled replacement.
 */
class DocumentResource extends Resource
{
    protected static ?string $model = Document::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Knowledge';

    protected static ?string $navigationLabel = 'Documents';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $due = Document::query()->where('status', 'live')->whereDate('review_by', '<=', today())->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        $max = (int) config('assistant.knowledge.max_upload_mb', 25) * 1024;

        return $schema->components([
            Section::make('Document')->schema([
                FileUpload::make('file_path')
                    ->label('File')
                    ->disk(config('assistant.knowledge.disk'))
                    ->directory('knowledge')
                    ->visibility('private')
                    ->acceptedFileTypes([
                        'application/pdf',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'text/plain', 'text/markdown',
                    ])
                    ->maxSize($max)
                    ->storeFileNamesIn('original_name')
                    ->required()
                    ->helperText('PDF or Word (.docx), up to 25 MB. Scanned PDFs need text first.'),
                TextInput::make('title')->required()->maxLength(200),
                Select::make('audience')->options(Audience::options())->required()->default('agents')->native(false)
                    ->helperText('Public documents can be quoted on the website. Agents and Internal never reach the website.'),
            ])->columns(1),
            Section::make('Publishing')->schema([
                Select::make('status')->options(['draft' => 'Draft', 'live' => 'Live', 'retired' => 'Retired'])
                    ->default('draft')->required()->native(false),
                DateTimePicker::make('publish_at')->label('Publish automatically at')->seconds(false)
                    ->helperText('Leave empty to publish by hand.'),
                Select::make('replaces_id')->label('Replaces')
                    ->relationship('replaces', 'title', fn ($query) => $query->where('status', 'live'))
                    ->searchable()->preload()
                    ->helperText('The replaced document retires when this one goes live.'),
                DatePicker::make('review_by')->label('Review by'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')
                    ->description(fn (Document $r) => strtoupper($r->source_type).($r->pages ? ' · '.$r->pages.' pages' : '').($r->replaces ? ' · replaces '.$r->replaces->title : '')),
                TextColumn::make('audience')->label('Who can see it')->badge()
                    ->color(fn ($state) => match ($state) { 'public' => 'success', 'agents' => 'primary', default => 'gray' })
                    ->formatStateUsing(fn ($state) => Audience::from($state)->label()),
                TextColumn::make('status')->badge()
                    ->state(fn (Document $r) => $r->status === 'live' && $r->review_by && $r->review_by->isPast() ? 'review due' : $r->status)
                    ->color(fn ($state) => match ($state) { 'live' => 'success', 'draft' => 'warning', 'review due', 'failed' => 'danger', default => 'gray' }),
                TextColumn::make('used_count')->label('Used')->numeric()->sortable()->alignEnd(),
                TextColumn::make('review_by')->label('Review by')->date('j M Y')->sortable()
                    ->color(fn (Document $r) => $r->review_by?->isPast() ? 'danger' : null),
                TextColumn::make('uploader.name')->label('Updated by')->toggleable(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('audience')->options(Audience::options()),
                SelectFilter::make('status')->options(['draft' => 'Draft', 'live' => 'Live', 'retired' => 'Retired', 'failed' => 'Failed']),
            ])
            ->recordActions([
                Action::make('publish')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (Document $r) => $r->status === 'draft')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Document $r) => $r->audience === 'public' ? 'This document will be quoted on the public website.' : 'The assistant will start using this document now.')
                    ->action(fn (Document $r) => $r->update(['status' => 'live'])),
                Action::make('retire')->icon(Heroicon::OutlinedArchiveBox)->color('gray')
                    ->visible(fn (Document $r) => $r->status === 'live')
                    ->requiresConfirmation()
                    ->action(fn (Document $r) => $r->update(['status' => 'retired'])),
                Action::make('reindex')->label('Re-read file')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->action(function (Document $r) {
                        IndexKnowledgeSource::dispatch('document', $r->id);
                        Notification::make()->title('Re-reading the file')->success()->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDocuments::route('/'),
            'create' => Pages\CreateDocument::route('/create'),
            'edit' => Pages\EditDocument::route('/{record}/edit'),
        ];
    }

    /** Fill source type and uploader from the uploaded file. */
    public static function prepare(array $data): array
    {
        $data['source_type'] = TextExtractor::typeFor((string) ($data['original_name'] ?? $data['file_path'] ?? '')) ?? 'text';
        $data['uploaded_by'] = auth()->id();

        return $data;
    }
}
