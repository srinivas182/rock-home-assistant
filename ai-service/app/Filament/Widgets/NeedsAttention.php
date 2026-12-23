<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\Conversation;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Conversations marked unhelpful or without an answer that nobody has reviewed.
 */
class NeedsAttention extends TableWidget
{
    protected static ?string $heading = 'Needs your attention';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ConversationResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Conversation::query()->where('review_status', 'open')
                ->where(fn ($q) => $q->where('rating', 'unhelpful')->orWhere('had_no_answer', true))
                ->latest('last_message_at'))
            ->paginated([5])
            ->columns([
                TextColumn::make('title')->label('Question')->wrap()->limit(100),
                TextColumn::make('role')->badge(),
                TextColumn::make('reason')->label('Why')->badge()->color('danger')
                    ->state(fn (Conversation $r) => $r->rating === 'unhelpful' ? 'Marked unhelpful' : 'No answer found'),
                TextColumn::make('last_message_at')->label('When')->since(),
            ])
            ->recordUrl(fn (Conversation $r) => ConversationResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nothing to review')
            ->emptyStateDescription('Unhelpful answers and knowledge gaps will appear here.');
    }
}
