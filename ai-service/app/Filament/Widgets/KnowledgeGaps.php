<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\Faqs\FaqResource;
use App\Models\Conversation;
use Filament\Widgets\Widget;

/**
 * Questions the assistant could not answer in the last 30 days, so the team
 * knows which FAQ or document to add next.
 */
class KnowledgeGaps extends Widget
{
    protected static ?int $sort = 5;

    protected string $view = 'filament.widgets.question-list';

    public static function canView(): bool
    {
        return ConversationResource::canViewAny();
    }

    protected function getViewData(): array
    {
        return [
            'heading' => 'Knowledge gaps',
            'empty' => 'Every question in the last 30 days got an answer.',
            'rows' => TopQuestions::group(Conversation::query()
                ->where('created_at', '>=', now()->subDays(30))
                ->where('had_no_answer', true)),
            'action' => ['label' => 'Add an FAQ', 'url' => FaqResource::getUrl('create')],
        ];
    }
}
