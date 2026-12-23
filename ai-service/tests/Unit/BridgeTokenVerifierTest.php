<?php

namespace Tests\Unit;

use App\Assistant\Identity\BridgeTokenVerifier;
use App\Assistant\Identity\InvalidBridgeToken;
use App\Assistant\Identity\Role;
use Tests\TestCase;

class BridgeTokenVerifierTest extends TestCase
{
    private function verifier(): BridgeTokenVerifier
    {
        return app(BridgeTokenVerifier::class);
    }

    public function test_valid_agent_chat_token_gives_agent_actor(): void
    {
        $actor = $this->verifier()->verify($this->bridgeToken('agent', 214, 'chat', ['mobile_token' => 'abc']), 'chat');

        $this->assertSame(Role::Agent, $actor->role);
        $this->assertSame(214, $actor->id);
        $this->assertSame('abc', $actor->mobileToken);
        $this->assertSame('RA000214', $actor->agentCode());
    }

    public function test_staff_permissions_are_carried_and_sanitised(): void
    {
        $actor = $this->verifier()->verify($this->bridgeToken('staff', 7, 'chat', ['staff_perms' => ['earningsView', 'bad perm!', 5]]), 'chat');

        $this->assertSame(['earningsView'], $actor->staffPermissions);
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($this->bridgeToken('admin', 1, 'chat', [], 300, 'another-secret-another-secret-another-secret'), 'chat');
    }

    public function test_changed_claims_break_the_signature(): void
    {
        [$h, $p, $s] = explode('.', $this->bridgeToken('agent', 214));
        $claims = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        $claims['sub'] = 'admin:1';
        $claims['role'] = 'admin';
        $forged = $h.'.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.'.$s;

        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($forged, 'chat');
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($this->bridgeToken('agent', 1, 'chat', ['iat' => time() - 900, 'exp' => time() - 600]), 'chat');
    }

    public function test_token_for_another_purpose_is_rejected(): void
    {
        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($this->bridgeToken('admin', 1, 'chat'), 'sso');
    }

    public function test_sso_token_can_only_be_used_once(): void
    {
        $token = $this->bridgeToken('admin', 1, 'sso', [], 60);
        $this->verifier()->verify($token, 'sso');

        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($token, 'sso');
    }

    public function test_subject_must_match_role(): void
    {
        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($this->bridgeToken('agent', 1, 'chat', ['sub' => 'admin:1']), 'chat');
    }

    public function test_none_algorithm_is_rejected(): void
    {
        $b = fn ($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $token = $b(json_encode(['alg' => 'none'])).'.'.$b(json_encode(['sub' => 'admin:1', 'role' => 'admin'])).'.';

        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($token, 'chat');
    }

    public function test_overlong_lifetime_is_rejected(): void
    {
        $this->expectException(InvalidBridgeToken::class);
        $this->verifier()->verify($this->bridgeToken('admin', 1, 'chat', [], 3600), 'chat');
    }
}
