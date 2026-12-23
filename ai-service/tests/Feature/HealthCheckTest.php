<?php

namespace Tests\Feature;

use App\Assistant\Health\HealthChecker;
use App\Assistant\Tools\Sql\ViewCatalog;
use App\Jobs\HealthHeartbeat;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createReadOnlyViews();
        foreach (array_keys(ViewCatalog::VIEWS) as $view) {
            if (! Schema::hasTable($view)) {
                Schema::create($view, fn ($t) => $t->id());
            }
        }
        config([
            'assistant.turnstile.secret' => 'ts-secret', 'assistant.turnstile.site_key' => 'ts-site',
            'assistant.claude.api_key' => 'sk-ant-test-key', 'assistant.embeddings.api_key' => 'voyage-test-key',
            'assistant.rightally.allowed_origins' => ['https://app.homerockrealty.com'],
            'queue.default' => 'redis',
        ]);
        Setting::query()->updateOrCreate(['key' => 'public.calendars'], ['value' => [['key' => 'intro', 'label' => 'Intro', 'url' => 'https://calendly.com/homerock/intro', 'when' => 'default']]]);
        Cache::put(HealthChecker::SCHEDULER_KEY, time() - 30);
        Cache::put(HealthChecker::QUEUE_KEY, time() - 60);
    }

    private function statusOf(string $name, bool $live = false): string
    {
        foreach (app(HealthChecker::class)->run($live) as $r) {
            if ($r->name === $name) {
                return $r->status;
            }
        }
        $this->fail("No check named {$name}");
    }

    public function test_healthy_setup_passes(): void
    {
        $this->artisan('assistant:health')->assertExitCode(0);
    }

    public function test_short_bridge_secret_fails(): void
    {
        config(['assistant.bridge.secret' => 'too-short']);

        $this->artisan('assistant:health')->assertExitCode(1);
        $this->assertSame('fail', $this->statusOf('RightAlly bridge secret'));
    }

    public function test_missing_view_fails(): void
    {
        Schema::drop('ai_v_events');

        $this->assertSame('fail', $this->statusOf('Read-only views'));
    }

    public function test_stale_scheduler_and_queue_fail(): void
    {
        Cache::put(HealthChecker::SCHEDULER_KEY, time() - 3600);
        Cache::put(HealthChecker::QUEUE_KEY, time() - 3600);

        $this->assertSame('fail', $this->statusOf('Scheduler'));
        $this->assertSame('fail', $this->statusOf('Background jobs'));
    }

    public function test_website_live_without_turnstile_fails(): void
    {
        config(['assistant.turnstile.secret' => null]);

        $this->assertSame('fail', $this->statusOf('Website assistant'));
    }

    public function test_debug_in_production_fails(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config(['app.debug' => true]);

        $this->assertSame('fail', $this->statusOf('App settings'));
    }

    public function test_heartbeat_job_stamps_queue_key(): void
    {
        Cache::forget(HealthChecker::QUEUE_KEY);
        (new HealthHeartbeat)->handle();

        $this->assertNotNull(Cache::get(HealthChecker::QUEUE_KEY));
    }

    public function test_live_checks_pass_against_healthy_services(): void
    {
        Http::fake([
            'api.anthropic.com/v1/models/*' => Http::response(['id' => 'claude-sonnet-5-5']),
            'api.voyageai.com/*' => Http::response(['data' => [['embedding' => array_fill(0, 1024, 0.1)]]]),
            'rightally.test/ai_bridge/token' => Http::response(['error' => 'not_logged_in'], 401),
            'rightally.test' => Http::response('<html></html>'),
        ]);
        config(['assistant.claude.base_url' => 'https://api.anthropic.com']);

        $this->artisan('assistant:health', ['--live' => true])->assertExitCode(0);
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'sk-ant-test-key'));
    }

    public function test_live_checks_catch_bad_key_and_missing_bridge(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::response(['error' => ['type' => 'authentication_error']], 401),
            'api.voyageai.com/*' => Http::response(['data' => [['embedding' => array_fill(0, 512, 0.1)]]]),
            'rightally.test/ai_bridge/token' => Http::response('Not found', 404),
            'rightally.test' => Http::response('<html></html>'),
        ]);
        config(['assistant.claude.base_url' => 'https://api.anthropic.com']);

        $this->assertSame('fail', $this->statusOf('Claude', true));
        $this->assertSame('fail', $this->statusOf('Voyage embeddings', true));
        $this->assertSame('fail', $this->statusOf('RightAlly', true));
    }

    public function test_json_output_never_contains_secrets(): void
    {
        $this->artisan('assistant:health', ['--json' => true])
            ->expectsOutputToContain('"healthy": true')
            ->doesntExpectOutputToContain('sk-ant-test-key')
            ->doesntExpectOutputToContain(config('assistant.bridge.secret'))
            ->assertExitCode(0);
    }
}
