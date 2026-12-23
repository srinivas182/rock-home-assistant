<?php

namespace Tests\Feature;

use App\Assistant\Settings\SettingsRepository;
use App\Models\Faq;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicAssistantTest extends TestCase
{
    use RefreshDatabase;

    private const VISITOR = 'visitor_abcdefghijklmnop1234';

    public function test_visitors_only_get_knowledge_and_booking_tools_and_public_knowledge(): void
    {
        Faq::query()->create(['question' => 'How is revenue share paid?', 'answer' => 'Revenue share is paid monthly.', 'audience' => 'public', 'status' => 'live']);
        Faq::query()->create(['question' => 'Internal revenue share override process', 'answer' => 'Secret override steps.', 'audience' => 'internal', 'status' => 'live']);

        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claudeToolUse('search_knowledge', ['query' => 'revenue share paid']))
            ->push($this->claudeText('Revenue share is paid monthly.'))]);

        $this->postJson('/api/v1/public/chat', ['message' => 'How is revenue share paid?', 'visitor_id' => self::VISITOR])
            ->assertOk()
            ->assertJsonPath('answer', 'Revenue share is paid monthly.');

        Http::assertSent(function (Request $r) {
            $names = array_column($r->data()['tools'] ?? [], 'name');
            sort($names);

            return $names === ['offer_booking', 'search_knowledge'];
        });
        // The tool result sent back to Claude contains the public FAQ but never the internal one.
        Http::assertSent(function (Request $r) {
            $body = json_encode($r->data());

            return str_contains($body, 'paid monthly') && ! str_contains($body, 'Secret override');
        });
    }

    public function test_offer_booking_returns_form_action(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->claudeToolUse('offer_booking', ['reason' => 'licensed in Texas, wants a call']))
            ->push($this->claudeText("I've opened a short form so our team can call you."))]);

        $this->postJson('/api/v1/public/chat', ['message' => 'Can I talk to someone this week?', 'visitor_id' => self::VISITOR])
            ->assertOk()
            ->assertJsonPath('actions.0.type', 'show_booking_form')
            ->assertJsonPath('actions.0.reason', 'licensed in Texas, wants a call');
    }

    public function test_lead_goes_to_rightally_with_consent_and_returns_calendly_link(): void
    {
        app(SettingsRepository::class)->set('public.calendars', [['key' => 'intro', 'label' => 'Intro', 'url' => 'https://calendly.com/homerock/intro', 'when' => 'default']]);
        Http::fake(['rightally.test/site/agent_lead' => Http::response(['success' => true, 'lead_id' => 55])]);

        $res = $this->postJson('/api/v1/public/lead', [
            'first_name' => 'Jordan', 'last_name' => 'Ellis', 'email' => 'Jordan@Example.com', 'phone' => '(713) 555-0144',
            'licensed' => true, 'location' => 'Houston, TX', 'consent' => true, 'visitor_id' => self::VISITOR,
        ])->assertOk();

        $this->assertStringStartsWith('https://calendly.com/homerock/intro?name=Jordan+Ellis&email=jordan%40example.com', $res->json('calendar_url'));
        $lead = Lead::query()->first();
        $this->assertSame('sent', $lead->forward_status);
        $this->assertTrue($lead->consent);
        $this->assertNotNull($lead->consent_at);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://rightally.test/site/agent_lead'
            && $r['first_name'] === 'Jordan' && $r['license'] === 'Yes' && str_contains($r['message'], 'AI website assistant'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'anthropic.com'));
    }

    public function test_lead_without_consent_is_rejected(): void
    {
        Http::fake();
        $this->postJson('/api/v1/public/lead', [
            'first_name' => 'Jordan', 'last_name' => 'Ellis', 'email' => 'j@example.com', 'phone' => '7135550144',
            'consent' => false, 'visitor_id' => self::VISITOR,
        ])->assertStatus(422);
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_public_assistant_can_be_switched_off(): void
    {
        app(SettingsRepository::class)->set('public.enabled', false);
        Http::fake();

        $this->postJson('/api/v1/public/chat', ['message' => 'Hi', 'visitor_id' => self::VISITOR])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_cors_allows_only_configured_origins(): void
    {
        $this->withHeaders(['Origin' => 'https://rightally.test', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/public/chat')
            ->assertHeader('Access-Control-Allow-Origin', 'https://rightally.test');

        $res = $this->withHeaders(['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/v1/public/chat');
        $this->assertNotSame('https://evil.example', $res->headers->get('Access-Control-Allow-Origin'));
    }
}
