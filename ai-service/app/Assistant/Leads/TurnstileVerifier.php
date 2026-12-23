<?php

namespace App\Assistant\Leads;

use Illuminate\Http\Client\Factory as Http;

/**
 * Cloudflare Turnstile check for the public chat and booking form.
 * When no secret is configured (local development) every token passes.
 */
class TurnstileVerifier
{
    public function __construct(private readonly Http $http, private readonly ?string $secret) {}

    public function enabled(): bool
    {
        return ! empty($this->secret);
    }

    public function verify(?string $token, ?string $ip): bool
    {
        if (! $this->enabled()) {
            return true;
        }
        if (! $token) {
            return false;
        }
        $response = $this->http->asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => $this->secret,
            'response' => $token,
            'remoteip' => $ip,
        ]);

        return $response->successful() && $response->json('success') === true;
    }
}
