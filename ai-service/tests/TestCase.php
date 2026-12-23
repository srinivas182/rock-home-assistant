<?php

namespace Tests;

use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    public const SECRET = 'test-secret-test-secret-test-secret-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        // Tests use one in-memory SQLite database for everything, including the read-only views.
        config(['assistant.readonly.connection' => config('database.default')]);
        Http::preventStrayRequests();
    }

    /** Mint a bridge token exactly as ci-bridge/Ai_bridge.php does. */
    protected function bridgeToken(string $role, int $id, string $purpose = 'chat', array $extra = [], int $ttl = 300, ?string $secret = null): string
    {
        $b = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $now = time();
        $claims = array_merge([
            'sub' => "{$role}:{$id}", 'role' => $role, 'name' => 'Test '.ucfirst($role), 'purpose' => $purpose,
            'iss' => 'homerock-rightally', 'aud' => 'homerock-ai', 'iat' => $now, 'nbf' => $now - 5,
            'exp' => $now + $ttl, 'jti' => bin2hex(random_bytes(8)),
        ], $extra);
        $h = $b(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $p = $b(json_encode($claims));

        return $h.'.'.$p.'.'.$b(hash_hmac('sha256', "{$h}.{$p}", $secret ?? self::SECRET, true));
    }

    protected function agent(int $id = 214, ?string $mobileToken = 'mobile-token'): Actor
    {
        return new Actor(Role::Agent, $id, 'Maria Lopez', mobileToken: $mobileToken);
    }

    protected function admin(int $id = 1): Actor
    {
        return new Actor(Role::Admin, $id, 'Super Admin', adminLevel: 'super', mobileToken: 'admin-mobile-token');
    }

    protected function staff(array $perms, int $id = 7): Actor
    {
        return new Actor(Role::Staff, $id, 'James Carter', staffPermissions: $perms);
    }

    /** A Claude Messages API response body. */
    protected function claudeText(string $text): array
    {
        return ['id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 1200, 'output_tokens' => 150]];
    }

    protected function claudeToolUse(string $name, array $input, string $id = 'toolu_1'): array
    {
        return ['id' => 'msg_'.uniqid(), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]], 'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 60]];
    }

    /** Create the ai_v_* views as plain tables in the test database. */
    protected function createReadOnlyViews(): void
    {
        $schema = \Illuminate\Support\Facades\Schema::connection(config('assistant.readonly.connection'));
        $schema->create('ai_v_agents', function ($t) {
            foreach (['agent_id', 'agent_code', 'first_name', 'last_name', 'email', 'phone', 'status', 'agent_rank', 'office_location', 'sponsor_id', 'team_name'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('plan_id')->nullable();
            $t->integer('total_downline')->default(0);
            foreach (['joined_at', 'license_expiry', 'cap_start_date', 'cap_expiry_date'] as $c) {
                $t->date($c)->nullable();
            }
            foreach (['capped_at', 'cap_paid_so_far', 'post_cap_paid_so_far', 'after_cap_amount'] as $c) {
                $t->decimal($c, 14, 2)->nullable();
            }
        });
        $schema->create('ai_v_plans', function ($t) {
            $t->integer('plan_id');
            $t->string('plan_name');
            $t->decimal('cap_amount', 14, 2)->nullable();
            $t->decimal('post_cap_fee', 14, 2)->nullable();
            $t->decimal('monthly_fee', 14, 2)->nullable();
        });
        $schema->create('ai_v_withdrawals', function ($t) {
            $t->integer('withdrawal_id');
            $t->string('agent_id');
            $t->decimal('amount', 14, 2);
            $t->decimal('net_paid', 14, 2);
            $t->string('status');
            $t->dateTime('requested_at');
        });
        $schema->create('ai_v_transactions', function ($t) {
            $t->integer('transaction_id');
            $t->string('order_code');
            $t->string('agent_id');
            $t->date('closing_date');
            $t->decimal('property_price', 14, 2);
            $t->decimal('gross_commission', 14, 2);
            $t->string('state')->nullable();
            $t->string('buyer_name')->nullable();
        });
    }
}
