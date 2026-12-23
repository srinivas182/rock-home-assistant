<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Website assistant: on/off, greeting, tone, topics to hand to a person,
 * Calendly links, consent wording and lead alerts.
 */
class WebsiteAssistant extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Website assistant';

    protected function keys(): array
    {
        return ['public.enabled', 'public.greeting', 'public.tone', 'public.languages', 'public.handoff_topics',
            'public.calendars', 'public.consent_text', 'public.lead_alert_emails', 'public.privacy_url'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Voice')->schema([
                Toggle::make('public__enabled')->label('Live on the website'),
                Textarea::make('public__greeting')->label('Greeting')->rows(2)->maxLength(400)->required(),
                Select::make('public__tone')->label('Tone')->native(false)->options([
                    'Warm and professional' => 'Warm and professional',
                    'Friendly and casual' => 'Friendly and casual',
                    'Concise and formal' => 'Concise and formal',
                ])->required(),
                Select::make('public__languages')->label('Languages')->native(false)->options([
                    'English' => 'English only',
                    'English and Spanish' => 'English and Spanish',
                ])->required(),
                TagsInput::make('public__handoff_topics')->label('Topics it always hands to a person')
                    ->helperText('The assistant offers a call instead of answering these.'),
            ])->columns(2),
            Section::make('Booking')->schema([
                Repeater::make('public__calendars')->label('Calendly links')->schema([
                    TextInput::make('key')->label('Key')->required()->alphaDash()->maxLength(32),
                    TextInput::make('label')->required()->maxLength(80),
                    TextInput::make('url')->label('Calendly URL')->url()->required()->placeholder('https://calendly.com/…')
                        ->rule('starts_with:https://'),
                    TextInput::make('when')->label('Use when')->placeholder('default, or e.g. "visitor leads a team"')->required(),
                ])->columns(4)->defaultItems(1)->reorderable(false),
                Textarea::make('public__consent_text')->label('Consent wording shown on the form')->rows(3)->required()
                    ->helperText('Have your lawyer approve this wording (TCPA).'),
                TagsInput::make('public__lead_alert_emails')->label('Send new lead alerts to')->placeholder('name@homerockrealty.com')
                    ->nestedRecursiveRules(['email']),
                TextInput::make('public__privacy_url')->label('Privacy notice link')->url(),
            ]),
        ]);
    }
}
