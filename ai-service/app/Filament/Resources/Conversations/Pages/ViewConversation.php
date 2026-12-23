<?php

namespace App\Filament\Resources\Conversations\Pages;

use App\Assistant\Knowledge\Audience;
use App\Filament\Resources\Conversations\ConversationResource;
use App\Models\Correction;
use App\Models\Message;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * Transcript with sources, the audit of every tool call and the masking
 * count, plus "Add a correction" and "Mark reviewed".
 */
class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    protected string $view = 'filament.conversations.view';

    public function getTitle(): string
    {
        return $this->record->channel === 'public' ? 'Website visitor' : ($this->record->actor_name ?: 'Conversation');
    }

    protected function getHeaderActions(): array
    {
        $lastQuestion = Message::query()->where('conversation_id', $this->record->id)->where('role', 'user')->latest('id')->value('content');
        $lastAnswer = Message::query()->where('conversation_id', $this->record->id)->where('role', 'assistant')->latest('id')->first();

        return [
            Action::make('correct')->label('Add a correction')->icon(Heroicon::OutlinedPencilSquare)
                ->fillForm(['question' => $lastQuestion, 'audience' => $this->record->channel === 'public' ? 'public' : 'agents'])
                ->schema([
                    Textarea::make('question')->required()->rows(2),
                    Textarea::make('answer')->label('Correct answer')->required()->rows(6)
                        ->helperText('The assistant will use this answer for this and similar questions from now on. Do not include personal details.'),
                    Select::make('audience')->options(Audience::options())->required()->native(false),
                ])
                ->action(function (array $data) use ($lastAnswer) {
                    Correction::query()->create($data + ['message_id' => $lastAnswer?->id, 'status' => 'live', 'created_by' => auth()->id()]);
                    $this->record->update(['review_status' => 'reviewed']);
                    Notification::make()->title('Correction saved. The assistant will use it now.')->success()->send();
                }),
            Action::make('reviewed')->label('Mark reviewed')->color('gray')->icon(Heroicon::OutlinedCheck)
                ->visible(fn () => $this->record->review_status === 'open')
                ->action(fn () => $this->record->update(['review_status' => 'reviewed'])),
        ];
    }
}
