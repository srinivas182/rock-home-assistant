<?php

/**
 * HomeRock AI assistant configuration.
 *
 * Secrets and endpoints come from .env. Anything an admin may change while
 * the service is running (spending cap, access rules, greeting, Calendly
 * links) lives in the database and is edited in the back office; the values
 * here are only first-run defaults.
 */
return [

    'brand' => env('ASSISTANT_BRAND', 'HomeRock'),

    // Bridge tokens issued by application/controllers/Ai_bridge.php.
    'bridge' => [
        'secret' => env('AI_BRIDGE_SECRET'),
        'issuer' => 'homerock-rightally',
        'audience' => 'homerock-ai',
        'leeway' => 10,
    ],

    // The existing RightAlly app.
    'rightally' => [
        'base_url' => rtrim((string) env('RIGHTALLY_BASE_URL', ''), '/'),
        'mobile_api_prefix' => '/api/mobile/v1',
        'sso_url' => rtrim((string) env('RIGHTALLY_BASE_URL', ''), '/').'/ai_bridge/sso',
        'lead_endpoint' => rtrim((string) env('RIGHTALLY_BASE_URL', ''), '/').'/site/agent_lead',
        'timeout' => (int) env('RIGHTALLY_TIMEOUT', 12),
        // Origins allowed to call the internal and public chat APIs from a browser.
        'allowed_origins' => array_filter(array_map('trim', explode(',', (string) env('ASSISTANT_ALLOWED_ORIGINS', '')))),
    ],

    'claude' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'version' => '2023-06-01',
        'model' => env('ASSISTANT_MODEL', 'claude-sonnet-5-5'),
        'public_model' => env('ASSISTANT_PUBLIC_MODEL', 'claude-haiku-5-5'),
        'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 1500),
        'max_tool_rounds' => (int) env('ASSISTANT_MAX_TOOL_ROUNDS', 6),
        'timeout' => (int) env('ASSISTANT_CLAUDE_TIMEOUT', 60),
        // US dollars per million tokens, used for the spending cap. Update when pricing changes.
        'pricing' => [
            'claude-sonnet-5-5' => ['input' => (float) env('PRICE_SONNET_IN', 3.00), 'output' => (float) env('PRICE_SONNET_OUT', 15.00)],
            'claude-haiku-5-5' => ['input' => (float) env('PRICE_HAIKU_IN', 1.00), 'output' => (float) env('PRICE_HAIKU_OUT', 5.00)],
        ],
    ],

    'embeddings' => [
        'provider' => env('EMBEDDINGS_PROVIDER', 'voyage'),
        'api_key' => env('VOYAGE_API_KEY'),
        'base_url' => env('VOYAGE_BASE_URL', 'https://api.voyageai.com/v1'),
        'model' => env('VOYAGE_MODEL', 'voyage-3.5'),
        'dimensions' => (int) env('VOYAGE_DIMENSIONS', 1024),
    ],

    'knowledge' => [
        'chunk_words' => 220,
        'chunk_overlap_words' => 40,
        'max_upload_mb' => 25,
        'top_k' => 6,
        'disk' => env('KNOWLEDGE_DISK', 'local'),
    ],

    'readonly' => [
        // Connection that uses the ai_ro MariaDB user (SELECT on ai_v_* views only).
        'connection' => 'readonly',
        'statement_timeout_seconds' => 5,
        'max_rows' => 200,
    ],

    'turnstile' => [
        'secret' => env('TURNSTILE_SECRET'),
        'site_key' => env('TURNSTILE_SITE_KEY'),
    ],

    'defaults' => [
        'daily_spend_cap_usd' => 150,
        'questions_per_hour' => 30,
        'public_questions_per_hour_per_ip' => 20,
    ],

    'emergency_admin' => [
        'email' => env('EMERGENCY_ADMIN_EMAIL'),
    ],
];
