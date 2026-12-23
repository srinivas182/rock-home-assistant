<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Spending cap, rate limits, internal on/off and data retention.
 */
class LimitsAndPrivacy extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Limits and privacy';

    protected function keys(): array
    {
        return ['internal.enabled', 'internal.greeting', 'limits.daily_spend_cap_usd', 'limits.questions_per_hour',
            'limits.public_questions_per_hour_per_ip', 'privacy.conversation_retention_days', 'privacy.lead_retention_days'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Internal assistant')->schema([
                Toggle::make('internal__enabled')->label('On for admins, staff and agents'),
                Textarea::make('internal__greeting')->label('Greeting')->rows(2)->maxLength(400),
            ]),
            Section::make('Safety limits')->schema([
                TextInput::make('limits__daily_spend_cap_usd')->label('Daily Claude spending cap')->prefix('$')->numeric()->minValue(1)->maxValue(5000)->required()
                    ->helperText('The assistant pauses for the rest of the day when this is reached.'),
                TextInput::make('limits__questions_per_hour')->label('Questions per person per hour')->numeric()->minValue(1)->maxValue(500)->required(),
                TextInput::make('limits__public_questions_per_hour_per_ip')->label('Website questions per visitor per hour')->numeric()->minValue(1)->maxValue(200)->required(),
            ])->columns(3),
            Section::make('Data retention')->schema([
                TextInput::make('privacy__conversation_retention_days')->label('Keep conversations for (days)')->numeric()->minValue(30)->maxValue(3650)->default(365),
                TextInput::make('privacy__lead_retention_days')->label('Keep website leads for (days)')->numeric()->minValue(30)->maxValue(3650)->default(730),
            ])->columns(2)->description('Older records are deleted nightly. Names and contact details are always masked before anything reaches Claude.'),
        ]);
    }
}
