<?php

namespace App\Assistant\Identity;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Verifies HS256 tokens issued by Ai_bridge.php in the RightAlly app.
 *
 * Checks signature (constant time), algorithm, issuer, audience, purpose,
 * time window and role shape. Single sign-on tokens are one-time: their jti is
 * remembered until expiry so a captured URL cannot be replayed.
 */
final class BridgeTokenVerifier
{
    public function __construct(
        private readonly Cache $cache,
        private readonly string $secret,
        private readonly string $issuer,
        private readonly string $audience,
        private readonly int $leeway = 10,
    ) {}

    /**
     * @throws InvalidBridgeToken
     */
    public function verify(string $token, string $purpose): Actor
    {
        if (strlen($this->secret) < 32) {
            throw new InvalidBridgeToken('Bridge secret is not configured.');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidBridgeToken('Malformed token.');
        }
        [$h, $p, $s] = $parts;

        $header = json_decode($this->decode($h), true);
        if (! is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
            throw new InvalidBridgeToken('Unsupported algorithm.');
        }

        $expected = hash_hmac('sha256', $h.'.'.$p, $this->secret, true);
        if (! hash_equals($expected, $this->decode($s))) {
            throw new InvalidBridgeToken('Bad signature.');
        }

        $claims = json_decode($this->decode($p), true);
        if (! is_array($claims)) {
            throw new InvalidBridgeToken('Unreadable claims.');
        }

        $now = time();
        if (($claims['iss'] ?? null) !== $this->issuer || ($claims['aud'] ?? null) !== $this->audience) {
            throw new InvalidBridgeToken('Wrong issuer or audience.');
        }
        if (($claims['purpose'] ?? null) !== $purpose) {
            throw new InvalidBridgeToken('Wrong purpose.');
        }
        if (! isset($claims['exp'], $claims['iat']) || $claims['exp'] + $this->leeway < $now) {
            throw new InvalidBridgeToken('Expired.');
        }
        if (isset($claims['nbf']) && $claims['nbf'] - $this->leeway > $now) {
            throw new InvalidBridgeToken('Not yet valid.');
        }
        if ($claims['exp'] - $claims['iat'] > 900) {
            throw new InvalidBridgeToken('Lifetime too long.');
        }

        if ($purpose === 'sso') {
            $jti = (string) ($claims['jti'] ?? '');
            if ($jti === '' || ! $this->cache->add('bridge-jti:'.$jti, 1, max(60, $claims['exp'] - $now + $this->leeway))) {
                throw new InvalidBridgeToken('Token already used.');
            }
        }

        return $this->toActor($claims);
    }

    private function toActor(array $claims): Actor
    {
        $role = Role::tryFrom((string) ($claims['role'] ?? ''));
        $sub = (string) ($claims['sub'] ?? '');
        if ($role === null || $role === Role::Visitor || ! preg_match('/^(admin|staff|agent):(\d+)$/', $sub, $m) || $m[1] !== $role->value) {
            throw new InvalidBridgeToken('Bad subject.');
        }

        $perms = array_values(array_filter(
            (array) ($claims['staff_perms'] ?? []),
            fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9_]{1,64}$/', $v)
        ));

        return new Actor(
            role: $role,
            id: (int) $m[2],
            displayName: mb_substr((string) ($claims['name'] ?? ''), 0, 120),
            adminLevel: $role === Role::Admin ? (($claims['admin_level'] ?? 'admin') === 'super' ? 'super' : 'admin') : null,
            staffPermissions: $role === Role::Staff ? $perms : [],
            mobileToken: is_string($claims['mobile_token'] ?? null) ? $claims['mobile_token'] : null,
        );
    }

    private function decode(string $value): string
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad) {
            $value .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode($value, true);
    }
}
