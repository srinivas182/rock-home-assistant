<?php

namespace App\Assistant\Settings;

use App\Models\AdminActivity;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Settings an admin can change in the back office while the service runs.
 * Cached for 60 seconds; every write is logged in admin_activity.
 */
class SettingsRepository
{
    public const DEFAULTS = [
        'internal.enabled' => true,
        'public.enabled' => true,
        'limits.daily_spend_cap_usd' => 150,
        'limits.questions_per_hour' => 30,
        'limits.public_questions_per_hour_per_ip' => 20,
        'agents.downline_all_levels' => true,
        'agents.downline_earnings_visible' => true,
        'public.greeting' => "Hi, I'm HomeRock's assistant. Ask me how HomeRock works for agents, or book a call with our team.",
        'public.tone' => 'Warm and professional',
        'public.languages' => 'English and Spanish',
        'public.handoff_topics' => [
            'Earnings guarantees or income projections',
            'Legal and contract terms',
            'Tax advice',
            'Neighbourhood, school or buyer comparisons',
        ],
        'public.calendars' => [
            ['key' => 'intro', 'label' => 'Join HomeRock: intro call', 'url' => '', 'when' => 'default'],
        ],
        'public.consent_text' => 'I agree that HomeRock Realty may call or text me about joining, including by automated means. Consent is not required to join.',
        'public.lead_alert_emails' => [],
        'public.privacy_url' => '',
        'privacy.conversation_retention_days' => 365,
        'privacy.lead_retention_days' => 730,
        'internal.greeting' => 'Ask me about your deals, earnings, caps, team or how HomeRock works.',
    ];

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : ($default ?? (self::DEFAULTS[$key] ?? null));
    }

    public function all(): array
    {
        return Cache::remember('assistant.settings', 60, function () {
            $stored = Setting::query()->pluck('value', 'key')->all();

            return array_replace(self::DEFAULTS, array_map(
                fn ($v) => is_array($v) && array_key_exists('v', $v) ? $v['v'] : $v,
                $stored
            ));
        });
    }

    public function set(string $key, mixed $value): void
    {
        $old = $this->get($key);
        Setting::query()->updateOrCreate(['key' => $key], ['value' => ['v' => $value], 'updated_by' => auth()->id()]);
        Cache::forget('assistant.settings');
        if ($old !== $value) {
            AdminActivity::record('setting.updated', null, ['key' => $key, 'from' => $old, 'to' => $value]);
        }
    }

    public function forget(): void
    {
        Cache::forget('assistant.settings');
    }
}
