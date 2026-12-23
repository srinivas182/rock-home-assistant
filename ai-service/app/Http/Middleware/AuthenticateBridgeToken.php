<?php

namespace App\Http\Middleware;

use App\Assistant\Identity\BridgeTokenVerifier;
use App\Assistant\Identity\InvalidBridgeToken;
use App\Assistant\Settings\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Internal chat: the widget sends the bridge token as a Bearer token.
 * The verified Actor is attached to the request for controllers and rate limits.
 */
class AuthenticateBridgeToken
{
    public function __construct(
        private readonly BridgeTokenVerifier $verifier,
        private readonly SettingsRepository $settings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        if ($token === '') {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        try {
            $actor = $this->verifier->verify($token, 'chat');
        } catch (InvalidBridgeToken) {
            return response()->json(['error' => 'invalid_token', 'message' => 'Please refresh the page and try again.'], 401);
        }

        if (! $this->settings->get('internal.enabled')) {
            return response()->json(['error' => 'disabled', 'message' => 'The assistant is switched off at the moment.'], 503);
        }

        $request->attributes->set('actor', $actor);

        return $next($request);
    }
}
