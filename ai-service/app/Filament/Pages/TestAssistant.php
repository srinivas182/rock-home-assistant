<?php

namespace App\Filament\Pages;

use App\Assistant\Identity\Role;
use App\Assistant\Knowledge\KnowledgePreview;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Test before you publish: ask as a website visitor, an agent or staff and
 * see the passages each would get (drafts included if you like) and the
 * answer Claude would write from them.
 */
class TestAssistant extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Knowledge';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Test before you publish';

    protected static ?string $navigationLabel = 'Test answers';

    protected string $view = 'filament.pages.test-assistant';

    public ?array $data = ['ask_as' => 'visitor', 'include_drafts' => true, 'question' => ''];

    public ?array $result = null;

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('ask_as')->label('Ask as')->native(false)->required()->options([
                'visitor' => 'Website visitor (public only)',
                'agent' => 'Agent (public and agents)',
                'staff' => 'Admin or staff (everything)',
            ]),
            TextInput::make('question')->required()->maxLength(500)->placeholder('How does revenue share work at HomeRock?'),
            Toggle::make('include_drafts')->label('Include drafts that are not published yet'),
        ])->columns(1);
    }

    public function passagesOnly(KnowledgePreview $preview): void
    {
        $this->runPreview($preview, false);
    }

    public function withAnswer(KnowledgePreview $preview): void
    {
        $this->runPreview($preview, true);
    }

    private function runPreview(KnowledgePreview $preview, bool $withAnswer): void
    {
        $state = $this->form->getState();
        $this->result = $preview->run(
            (string) $state['question'],
            Role::from($state['ask_as']),
            (bool) ($state['include_drafts'] ?? false),
            $withAnswer,
        );
    }
}
