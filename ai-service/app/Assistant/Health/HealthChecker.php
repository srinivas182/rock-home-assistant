<?php

namespace App\Assistant\Health;

use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Tools\Sql\ViewCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks everything the assistant needs to run safely. Local checks are
 * free and quick; "live" checks call Claude, Voyage and RightAlly over the
 * network (Claude's model lookup costs nothing; one Voyage embedding costs
 * a fraction of a cent). Never prints secrets.
 */
class HealthChecker
{
    /** Cache keys stamped by the scheduler and by a queued job. */
    public const SCHEDULER_KEY = 'assistant:health:scheduler';

    public const QUEUE_KEY = 'assistant:health:queue';

    /** Privileges the read-only user must never hold. */
    private const WRITE_PRIVILEGES = ['ALL PRIVILEGES', 'INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'CREATE', 'GRANT OPTION', 'FILE', 'SUPER'];

    public function __construct(private readonly SettingsRepository $settings) {}

    /** @return CheckResult[] */
    public function run(bool $live = false): array
    {
        $checks = [
            'App settings' => fn () => $this->appConfig(),
            'RightAlly bridge secret' => fn () => $this->bridgeSecret(),
            'Assistant database' => fn () => $this->database(),
            'Database migrations' => fn () => $this->migrations(),
            'Read-only views' => fn () => $this->readonlyViews(),
            'Read-only user rights' => fn () => $this->readonlyGrants(),
            'Cache and rate limits' => fn () => $this->cache(),
            'Document storage' => fn () => $this->storage(),
            'Scheduler' => fn () => $this->scheduler(),
            'Background jobs' => fn () => $this->queue(),
            'Allowed websites' => fn () => $this->allowedOrigins(),
            'Website assistant' => fn () => $this->websiteAssistant(),
            'Keys and addresses' => fn () => $this->keysPresent(),
        ];
        if ($live) {
            $checks['Claude'] = fn () => $this->claudeLive();
            $checks['Voyage embeddings'] = fn () => $this->voyageLive();
            $checks['RightAlly'] = fn () => $this->rightallyLive();
        }

        $results = [];
        foreach ($checks as $name => $check) {
            try {
                $results[] = $check();
            } catch (Throwable $e) {
                // Connection details only; never the password.
                $results[] = CheckResult::fail($name, Str::limit(preg_replace('/\s*\(Connection:.*$/s', '', $e->getMessage()), 160));
            }
        }

        return $results;
    }

    public static function failed(array $results): bool
    {
        foreach ($results as $r) {
            if ($r->status === CheckResult::FAIL) {
                return true;
            }
        }

        return false;
    }

    private function appConfig(): CheckResult
    {
        if (! config('app.key')) {
            return CheckResult::fail('App settings', 'APP_KEY is empty. Run php artisan key:generate.');
        }
        if (app()->environment('production') && config('app.debug')) {
            return CheckResult::fail('App settings', 'APP_DEBUG must be false in production.');
        }
        if (app()->environment('production') && ! str_starts_with((string) config('app.url'), 'https://')) {
            return CheckResult::warn('App settings', 'APP_URL should start with https://');
        }

        return CheckResult::ok('App settings', app()->environment().' environment');
    }

    private function bridgeSecret(): CheckResult
    {
        $secret = (string) config('assistant.bridge.secret');
        if ($secret === '') {
            return CheckResult::fail('RightAlly bridge secret', 'AI_BRIDGE_SECRET is empty.');
        }
        if (strlen($secret) < 32) {
            return CheckResult::fail('RightAlly bridge secret', 'AI_BRIDGE_SECRET must be at least 32 characters (use openssl rand -hex 32).');
        }

        return CheckResult::ok('RightAlly bridge secret', strlen($secret).' characters');
    }

    private function database(): CheckResult
    {
        DB::connection()->getPdo();
        DB::table('settings')->limit(1)->count();

        return CheckResult::ok('Assistant database', DB::connection()->getDriverName().' · '.DB::connection()->getDatabaseName());
    }

    private function migrations(): CheckResult
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return CheckResult::fail('Database migrations', 'Not installed. Run php artisan migrate --force.');
        }
        $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
        $pending = array_diff($files, $migrator->getRepository()->getRan());
        if ($pending !== []) {
            return CheckResult::fail('Database migrations', count($pending).' pending. Run php artisan migrate --force.');
        }

        return CheckResult::ok('Database migrations', 'Up to date');
    }

    private function readonlyViews(): CheckResult
    {
        $connection = DB::connection(config('assistant.readonly.connection'));
        $missing = [];
        foreach (array_keys(ViewCatalog::VIEWS) as $view) {
            try {
                $connection->select("SELECT 1 FROM {$view} LIMIT 1");
            } catch (Throwable) {
                $missing[] = $view;
            }
        }
        if ($missing !== []) {
            return CheckResult::fail('Read-only views', 'Cannot read: '.implode(', ', $missing).'. Run deploy/sql/02_readonly_views.sql.');
        }

        return CheckResult::ok('Read-only views', count(ViewCatalog::VIEWS).' views readable');
    }

    private function readonlyGrants(): CheckResult
    {
        $connection = DB::connection(config('assistant.readonly.connection'));
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return CheckResult::skip('Read-only user rights', 'Only checked on MariaDB.');
        }

        $grants = array_map(fn ($row) => (string) array_values((array) $row)[0], $connection->select('SHOW GRANTS'));
        foreach ($grants as $grant) {
            $upper = strtoupper($grant);
            foreach (self::WRITE_PRIVILEGES as $privilege) {
                if (preg_match('/\b'.preg_quote($privilege, '/').'\b/', Str::before($upper, ' ON '))) {
                    return CheckResult::fail('Read-only user rights', "The read-only user holds {$privilege}. It must have SELECT on the ai_v_ views only.");
                }
            }
            if (str_contains($upper, 'SELECT') && preg_match('/ ON [`"]?[^.]+[`"]?\.\*/', $upper)) {
                return CheckResult::fail('Read-only user rights', 'The read-only user can read whole databases. Grant SELECT on the ai_v_ views only.');
            }
        }

        return CheckResult::ok('Read-only user rights', 'SELECT on views only');
    }

    private function cache(): CheckResult
    {
        $key = 'assistant:health:probe:'.Str::random(8);
        Cache::put($key, 'ok', 30);
        $value = Cache::pull($key);

        return $value === 'ok'
            ? CheckResult::ok('Cache and rate limits', config('cache.default'))
            : CheckResult::fail('Cache and rate limits', 'Could not write to the '.config('cache.default').' cache.');
    }

    private function storage(): CheckResult
    {
        $disk = Storage::disk(config('assistant.knowledge.disk'));
        $path = 'health/'.Str::random(8).'.txt';
        $disk->put($path, 'ok');
        $ok = $disk->get($path) === 'ok';
        $disk->delete($path);

        return $ok
            ? CheckResult::ok('Document storage', 'Writable')
            : CheckResult::fail('Document storage', 'Uploaded documents cannot be saved.');
    }

    private function scheduler(): CheckResult
    {
        $last = Cache::get(self::SCHEDULER_KEY);
        if (! $last) {
            return CheckResult::warn('Scheduler', 'No heartbeat yet. Is the scheduler container running? (Wait 1 minute after start.)');
        }
        $age = time() - (int) $last;

        return $age <= 180
            ? CheckResult::ok('Scheduler', "Last ran {$age}s ago")
            : CheckResult::fail('Scheduler', 'Last ran '.intdiv($age, 60).' minutes ago. Scheduled publishing and pruning have stopped.');
    }

    private function queue(): CheckResult
    {
        if (config('queue.default') === 'sync') {
            return CheckResult::warn('Background jobs', 'QUEUE_CONNECTION is sync; large uploads will slow the back office.');
        }
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $last = Cache::get(self::QUEUE_KEY);
        if (! $last) {
            return CheckResult::warn('Background jobs', 'No heartbeat yet. Is the queue container running?');
        }
        $age = time() - (int) $last;
        if ($age > 900) {
            return CheckResult::fail('Background jobs', 'Last job ran '.intdiv($age, 60).' minutes ago. Document indexing has stopped.');
        }
        if ($failed > 0) {
            return CheckResult::warn('Background jobs', "{$failed} failed in the last 24 hours (php artisan queue:failed).");
        }

        return CheckResult::ok('Background jobs', "Last ran {$age}s ago");
    }

    private function allowedOrigins(): CheckResult
    {
        $origins = (array) config('assistant.rightally.allowed_origins');
        if ($origins === []) {
            return CheckResult::fail('Allowed websites', 'ASSISTANT_ALLOWED_ORIGINS is empty; the widget will be blocked.');
        }
        foreach ($origins as $origin) {
            if (! preg_match('#^https://[a-z0-9.-]+(:\d+)?$#i', $origin) && app()->environment('production')) {
                return CheckResult::warn('Allowed websites', "{$origin} should be an https origin with no path.");
            }
        }

        return CheckResult::ok('Allowed websites', implode(', ', $origins));
    }

    private function websiteAssistant(): CheckResult
    {
        $enabled = (bool) $this->settings->get('public.enabled');
        if (! $enabled) {
            return CheckResult::skip('Website assistant', 'Turned off in the back office.');
        }
        if (! config('assistant.turnstile.secret') || ! config('assistant.turnstile.site_key')) {
            return CheckResult::fail('Website assistant', 'Live without Turnstile keys; bookings are open to bots.');
        }
        $calendars = array_filter((array) $this->settings->get('public.calendars', []), fn ($c) => ! empty($c['url']));
        if ($calendars === []) {
            return CheckResult::warn('Website assistant', 'No Calendly link set; visitors cannot pick a time.');
        }

        return CheckResult::ok('Website assistant', 'Live, Turnstile on');
    }

    private function keysPresent(): CheckResult
    {
        $missing = array_keys(array_filter([
            'ANTHROPIC_API_KEY' => ! config('assistant.claude.api_key'),
            'VOYAGE_API_KEY' => ! config('assistant.embeddings.api_key'),
            'RIGHTALLY_BASE_URL' => ! config('assistant.rightally.base_url'),
        ]));
        if (in_array('ANTHROPIC_API_KEY', $missing, true) || in_array('RIGHTALLY_BASE_URL', $missing, true)) {
            return CheckResult::fail('Keys and addresses', 'Missing: '.implode(', ', $missing));
        }
        if ($missing !== []) {
            return CheckResult::warn('Keys and addresses', 'VOYAGE_API_KEY missing; knowledge search falls back to keywords.');
        }

        return CheckResult::ok('Keys and addresses', 'All set');
    }

    private function claudeLive(): CheckResult
    {
        if (! config('assistant.claude.api_key')) {
            return CheckResult::skip('Claude', 'No API key.');
        }
        $base = rtrim((string) config('assistant.claude.base_url'), '/');
        $problems = [];
        foreach (array_unique([config('assistant.claude.model'), config('assistant.claude.public_model')]) as $model) {
            $response = Http::timeout(15)->withHeaders([
                'x-api-key' => config('assistant.claude.api_key'),
                'anthropic-version' => config('assistant.claude.version'),
            ])->get("{$base}/v1/models/{$model}");
            if ($response->status() === 401) {
                return CheckResult::fail('Claude', 'The API key was rejected.');
            }
            if (! $response->successful()) {
                $problems[] = "{$model} (HTTP {$response->status()})";
            }
        }

        return $problems === []
            ? CheckResult::ok('Claude', 'Key valid; models available')
            : CheckResult::fail('Claude', 'Model not available: '.implode(', ', $problems));
    }

    private function voyageLive(): CheckResult
    {
        if (! config('assistant.embeddings.api_key')) {
            return CheckResult::skip('Voyage embeddings', 'No API key.');
        }
        $response = Http::timeout(15)->withToken(config('assistant.embeddings.api_key'))
            ->post(rtrim((string) config('assistant.embeddings.base_url'), '/').'/embeddings', [
                'model' => config('assistant.embeddings.model'),
                'input' => ['health check'],
                'output_dimension' => config('assistant.embeddings.dimensions'),
            ]);
        if (! $response->successful()) {
            return CheckResult::fail('Voyage embeddings', 'HTTP '.$response->status());
        }
        $dims = count((array) $response->json('data.0.embedding'));

        return $dims === (int) config('assistant.embeddings.dimensions')
            ? CheckResult::ok('Voyage embeddings', "{$dims} dimensions")
            : CheckResult::fail('Voyage embeddings', "Returned {$dims} dimensions; VOYAGE_DIMENSIONS is ".config('assistant.embeddings.dimensions'));
    }

    private function rightallyLive(): CheckResult
    {
        $base = (string) config('assistant.rightally.base_url');
        if ($base === '') {
            return CheckResult::skip('RightAlly', 'No address.');
        }
        $home = Http::timeout(15)->get($base);
        if ($home->serverError()) {
            return CheckResult::fail('RightAlly', 'Home page returned HTTP '.$home->status());
        }
        // The bridge answers 403 to a request without a signed-in session; 404 means it was not installed.
        $bridge = Http::timeout(15)->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($base.'/ai_bridge/token');
        if ($bridge->status() === 404) {
            return CheckResult::fail('RightAlly', 'Reachable, but Ai_bridge.php is not installed (HTTP 404 on /ai_bridge/token).');
        }

        return CheckResult::ok('RightAlly', 'Reachable; bridge installed');
    }
}
