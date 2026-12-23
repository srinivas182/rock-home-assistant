<?php

namespace App\Filament\Pages;

use App\Assistant\Settings\SettingsRepository;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Base for back office pages that edit SettingsRepository keys.
 * Subclasses list their keys; the form's state path is "data".
 */
abstract class SettingsPage extends Page
{
    protected string $view = 'filament.pages.settings';

    public ?array $data = [];

    /** @return string[] setting keys this page edits (dots become "__" in the form) */
    abstract protected function keys(): array;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageSettings();
    }

    public function mount(SettingsRepository $settings): void
    {
        $state = [];
        foreach ($this->keys() as $key) {
            $state[self::field($key)] = $settings->get($key);
        }
        $this->form->fill($state);
    }

    public function save(SettingsRepository $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $state = $this->form->getState();
        foreach ($this->keys() as $key) {
            if (array_key_exists(self::field($key), $state)) {
                $settings->set($key, $state[self::field($key)]);
            }
        }
        Notification::make()->title('Saved. Changes apply to the next question.')->success()->send();
    }

    public static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
