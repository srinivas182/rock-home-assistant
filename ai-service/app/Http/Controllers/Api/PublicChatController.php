<?php

namespace App\Http\Controllers\Api;

use App\Assistant\Chat\ChatOrchestrator;
use App\Assistant\Identity\Actor;
use App\Assistant\Leads\LeadForwarder;
use App\Assistant\Leads\TurnstileVerifier;
use App\Assistant\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Website assistant: anonymous visitors, knowledge-only tools, booking form.
 * No database access to RightAlly data and no internal tools.
 */
class PublicChatController extends Controller
{
    public function __construct(
        private readonly ChatOrchestrator $chat,
        private readonly TurnstileVerifier $turnstile,
        private readonly SettingsRepository $settings,
    ) {}

    public function config(): JsonResponse
    {
        return response()->json([
            'enabled' => (bool) $this->settings->get('public.enabled'),
            'greeting' => $this->settings->get('public.greeting'),
            'consent_text' => $this->settings->get('public.consent_text'),
            'privacy_url' => $this->settings->get('public.privacy_url'),
            'turnstile_site_key' => config('assistant.turnstile.site_key'),
            'brand' => config('assistant.brand'),
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        if (! $this->settings->get('public.enabled')) {
            return response()->json(['error' => 'disabled'], 503);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:1500'],
            'conversation_id' => ['nullable', 'uuid'],
            'visitor_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,64}$/'],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ]);

        // Turnstile is checked once per conversation; follow-ups reuse it.
        $verifiedKey = 'turnstile-ok:'.$data['visitor_id'];
        if (! cache()->has($verifiedKey)) {
            if (! $this->turnstile->verify($data['turnstile_token'] ?? null, $request->ip())) {
                return response()->json(['error' => 'verification_failed', 'message' => 'Please confirm you are human and try again.'], 422);
            }
            cache()->put($verifiedKey, true, now()->addHours(2));
        }

        $actor = Actor::visitor(hash('sha256', $data['visitor_id'].config('app.key')));
        $reply = $this->chat->ask($actor, $data['message'], $data['conversation_id'] ?? null, $this->ipHash($request));

        return response()->json($reply->toArray(), $reply->limited ? 429 : 200);
    }

    /**
     * The booking form posts here directly. Contact details never pass through Claude.
     */
    public function lead(Request $request, LeadForwarder $forwarder): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+().\-\s]{7,30}$/'],
            'licensed' => ['nullable', 'boolean'],
            'location' => ['nullable', 'string', 'max:150'],
            'consent' => ['required', 'accepted'],
            'calendar' => ['nullable', 'string', 'max:64'],
            'reason' => ['nullable', 'string', 'max:200'],
            'conversation_id' => ['nullable', 'uuid'],
            'visitor_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,64}$/'],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ]);

        if (! cache()->has('turnstile-ok:'.$data['visitor_id']) && ! $this->turnstile->verify($data['turnstile_token'] ?? null, $request->ip())) {
            return response()->json(['error' => 'verification_failed'], 422);
        }

        $visitorKey = 'visitor:'.hash('sha256', $data['visitor_id'].config('app.key'));
        $conversationId = isset($data['conversation_id'])
            ? Conversation::query()->whereKey($data['conversation_id'])->where('actor_key', $visitorKey)->value('id')
            : null;

        $lead = Lead::query()->create([
            'conversation_id' => $conversationId,
            'first_name' => strip_tags($data['first_name']),
            'last_name' => strip_tags($data['last_name']),
            'email' => strtolower($data['email']),
            'phone' => $data['phone'],
            'licensed' => $data['licensed'] ?? null,
            'location' => isset($data['location']) ? strip_tags($data['location']) : null,
            'consent' => true,
            'consent_text' => (string) $this->settings->get('public.consent_text'),
            'consent_at' => now(),
            'calendar_key' => $data['calendar'] ?? null,
            'ip_hash' => $this->ipHash($request),
        ]);

        $forwarder->forward($lead, strip_tags((string) ($data['reason'] ?? '')));
        $this->alertTeam($lead);

        $calendar = collect($this->settings->get('public.calendars', []))->firstWhere('key', $data['calendar'] ?? '')
            ?? collect($this->settings->get('public.calendars', []))->firstWhere('when', 'default')
            ?? collect($this->settings->get('public.calendars', []))->first();

        $calendarUrl = $this->calendlyUrl($calendar['url'] ?? '', $lead);

        return response()->json([
            'ok' => true,
            'calendar_url' => $calendarUrl,
            'message' => $calendarUrl ? 'Pick a time that suits you and our team will call you then.' : 'Our team will call you soon.',
        ]);
    }

    /**
     * Email the recruiting team about the new lead (addresses set in the back office).
     */
    private function alertTeam(Lead $lead): void
    {
        $to = array_values(array_filter((array) $this->settings->get('public.lead_alert_emails', []), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($to === []) {
            return;
        }
        try {
            \Illuminate\Support\Facades\Mail::raw(
                "New call request from the website assistant\n\n"
                ."Name: {$lead->first_name} {$lead->last_name}\nEmail: {$lead->email}\nPhone: {$lead->phone}\n"
                .'Licensed: '.($lead->licensed === null ? 'not said' : ($lead->licensed ? 'yes' : 'no'))."\n"
                .'Location: '.($lead->location ?: 'not said')."\nConsent to calls and texts: yes\n\n"
                .'Open the back office: '.url('/admin/leads'),
                fn ($m) => $m->to($to)->subject('New call request: '.$lead->first_name.' '.$lead->last_name)
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function calendlyUrl(string $url, Lead $lead): ?string
    {
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return null;
        }
        $sep = str_contains($url, '?') ? '&' : '?';

        return $url.$sep.http_build_query([
            'name' => trim($lead->first_name.' '.$lead->last_name),
            'email' => $lead->email,
        ]);
    }

    private function ipHash(Request $request): string
    {
        return hash('sha256', (string) $request->ip().'|'.config('app.key'));
    }
}
