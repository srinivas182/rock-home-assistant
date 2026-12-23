<?php

namespace App\Providers;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Claude\ClaudeClient;
use App\Assistant\Identity\BridgeTokenVerifier;
use App\Assistant\Knowledge\Chunker;
use App\Assistant\Knowledge\EmbeddingClient;
use App\Assistant\Leads\LeadForwarder;
use App\Assistant\Leads\TurnstileVerifier;
use App\Assistant\Settings\SettingsRepository;
use App\Assistant\Tools\Api;
use App\Assistant\Tools\Booking\OfferBooking;
use App\Assistant\Tools\Knowledge\SearchKnowledge;
use App\Assistant\Tools\Sql\OpenQuestionQuery;
use App\Assistant\Tools\ToolRegistry;
use App\Assistant\Tools\Views;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the assistant together: clients, verifier, tools and rate limits.
 */
class AssistantServiceProvider extends ServiceProvider
{
    /** Every tool the assistant knows. The registry filters them per person. */
    public const TOOLS = [
        // Existing RightAlly mobile API, called as the signed-in user.
        Api\AdminDashboardKpis::class,
        Api\AdminDashboardTrends::class,
        Api\AdminAgentTrends::class,
        Api\AdminAgents::class,
        Api\AdminTransactions::class,
        Api\AdminEarnings::class,
        Api\AdminLeaderboard::class,
        Api\AgentDashboardKpis::class,
        Api\AgentEarnings::class,
        Api\AgentTransactions::class,
        Api\AgentNetwork::class,
        Api\AgentLeaderboard::class,
        Api\AgentSupportTickets::class,
        // Fixed queries on the read-only views.
        Views\CapStatus::class,
        Views\Deductions::class,
        Views\Withdrawals::class,
        Views\WalletBalance::class,
        Views\Invoices::class,
        Views\LicenceExpiry::class,
        Views\RecruitingLeads::class,
        Views\SupportTickets::class,
        Views\UpcomingEvents::class,
        Views\PlansAndFees::class,
        Views\StaffTransactions::class,
        Views\StaffEarnings::class,
        Views\StaffAgents::class,
        // Open questions (admins, permitted staff).
        OpenQuestionQuery::class,
        // Knowledge and booking.
        SearchKnowledge::class,
        OfferBooking::class,
    ];

    public function register(): void
    {
        $this->app->singleton(SettingsRepository::class);
        $this->app->singleton(AccessPolicy::class);

        $this->app->singleton(BridgeTokenVerifier::class, fn (Application $app) => new BridgeTokenVerifier(
            $app['cache.store'],
            (string) config('assistant.bridge.secret'),
            config('assistant.bridge.issuer'),
            config('assistant.bridge.audience'),
            (int) config('assistant.bridge.leeway'),
        ));

        $this->app->singleton(ClaudeClient::class, fn (Application $app) => new ClaudeClient($app->make(Http::class), config('assistant.claude')));

        $this->app->singleton(Api\MobileApiClient::class, fn (Application $app) => new Api\MobileApiClient(
            $app->make(Http::class),
            (string) config('assistant.rightally.base_url'),
            (string) config('assistant.rightally.mobile_api_prefix'),
            (int) config('assistant.rightally.timeout'),
        ));

        $this->app->singleton(EmbeddingClient::class, fn (Application $app) => new EmbeddingClient($app->make(Http::class), config('assistant.embeddings')));

        $this->app->bind(Chunker::class, fn () => new Chunker(
            (int) config('assistant.knowledge.chunk_words'),
            (int) config('assistant.knowledge.chunk_overlap_words'),
        ));

        $this->app->singleton(LeadForwarder::class, fn (Application $app) => new LeadForwarder(
            $app->make(Http::class),
            (string) config('assistant.rightally.lead_endpoint'),
        ));

        $this->app->singleton(TurnstileVerifier::class, fn (Application $app) => new TurnstileVerifier(
            $app->make(Http::class),
            config('assistant.turnstile.secret'),
        ));

        $this->app->singleton(ToolRegistry::class, function (Application $app) {
            $registry = new ToolRegistry($app->make(AccessPolicy::class));
            foreach (self::TOOLS as $class) {
                $registry->register($app->make($class));
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        $settings = $this->app->make(SettingsRepository::class);

        RateLimiter::for('assistant-internal', function (Request $request) use ($settings) {
            $actor = $request->attributes->get('actor');

            return Limit::perHour((int) $settings->get('limits.questions_per_hour', 30))
                ->by($actor?->key() ?? $request->ip())
                ->response(fn () => response()->json(['error' => 'rate_limited', 'message' => 'You have asked a lot of questions this hour. Please try again shortly.'], 429));
        });

        RateLimiter::for('assistant-public', function (Request $request) use ($settings) {
            return [
                Limit::perHour((int) $settings->get('limits.public_questions_per_hour_per_ip', 20))->by('pub:'.$request->ip())
                    ->response(fn () => response()->json(['error' => 'rate_limited', 'message' => 'Please try again a little later, or book a call with our team.'], 429)),
                Limit::perMinute(6)->by('pub-burst:'.$request->ip()),
            ];
        });

        RateLimiter::for('assistant-leads', fn (Request $request) => Limit::perHour(5)->by('lead:'.$request->ip()));
    }
}
