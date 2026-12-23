<?php

namespace App\Assistant\Tools\Booking;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolResult;

/**
 * Shows the booking form in the website widget. Contact details are typed
 * into that form and go straight to our server, never through Claude.
 */
final class OfferBooking implements Tool
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function name(): string
    {
        return 'offer_booking';
    }

    public function description(): string
    {
        $calendars = collect($this->settings->get('public.calendars', []))
            ->map(fn ($c) => "{$c['key']} ({$c['label']}; use when: {$c['when']})")->implode('; ');

        return 'Show the visitor a form to book a call with the HomeRock team. Use when they want to talk to someone, '
            .'ask something you must hand to a person, or show interest in joining. Never ask for name, email or phone in chat. '
            .'Calendars: '.($calendars ?: 'intro (default)').'.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [
                'calendar' => ['type' => 'string', 'description' => 'Calendar key; omit for the default'],
                'reason' => ['type' => 'string', 'description' => 'Short reason, shown to the team with the lead'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function capability(): Capability
    {
        return Capability::Knowledge;
    }

    public function roles(): array
    {
        return [Role::Visitor];
    }

    public function run(Actor $actor, array $input): ToolResult
    {
        $calendars = collect($this->settings->get('public.calendars', []));
        $key = (string) ($input['calendar'] ?? '');
        $calendar = $calendars->firstWhere('key', $key) ?? $calendars->firstWhere('when', 'default') ?? $calendars->first();

        return new ToolResult(
            data: ['shown' => true, 'note' => 'The booking form is now on screen. Tell the visitor briefly; do not ask for contact details.'],
            source: 'Booking form',
            actions: [[
                'type' => 'show_booking_form',
                'calendar' => $calendar['key'] ?? 'intro',
                'title' => 'Book a call with our team',
                'consent_text' => $this->settings->get('public.consent_text'),
                'reason' => mb_substr((string) ($input['reason'] ?? ''), 0, 200),
            ]],
        );
    }
}
