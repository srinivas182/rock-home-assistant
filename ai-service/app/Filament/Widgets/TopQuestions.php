<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\Conversation;
use Filament\Widgets\Widget;
use Illuminate\Support\Str;

/**
 * The questions people opened conversations with most often in the last
 * seven days, grouped by their normalised wording.
 */
class TopQuestions extends Widget
{
    protected static ?int $sort = 4;

    protected string $view = 'filament.widgets.question-list';

    public static function canView(): bool
    {
        return ConversationResource::canViewAny();
    }

    protected function getViewData(): array
    {
        return [
            'heading' => 'Top questions this week',
            'empty' => 'No questions yet this week.',
            'rows' => self::group(Conversation::query()->where('created_at', '>=', now()->subDays(7))),
            'action' => null,
        ];
    }

    /**
     * Group conversation titles by normalised wording; most asked first.
     *
     * @return list<array{question: string, count: int, audience: string}>
     */
    public static function group($query, int $limit = 8): array
    {
        return $query->whereNotNull('title')->get(['title', 'channel'])
            ->groupBy(fn ($c) => Str::of($c->title)->lower()->replaceMatches('/[^a-z0-9 ]+/', '')->squish()->toString())
            ->map(fn ($group) => [
                'question' => Str::limit($group->first()->title, 90),
                'count' => $group->count(),
                'audience' => $group->contains('channel', 'public') ? 'Website' : 'Internal',
            ])
            ->sortByDesc('count')->take($limit)->values()->all();
    }
}
