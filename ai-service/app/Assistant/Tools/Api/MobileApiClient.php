<?php

namespace App\Assistant\Tools\Api;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/**
 * Calls the existing RightAlly mobile API (/api/mobile/v1/*) as the signed-in
 * user, using the short-lived access token from the bridge. The API itself
 * enforces role checks and agent tree scope, so answers match the dashboards.
 */
class MobileApiClient
{
    public function __construct(
        private readonly Http $http,
        private readonly string $baseUrl,
        private readonly string $prefix,
        private readonly int $timeout,
    ) {}

    public function get(string $token, string $path, array $query = []): array
    {
        if ($this->baseUrl === '') {
            throw new RuntimeException('RIGHTALLY_BASE_URL is not set.');
        }

        try {
            $response = $this->http
                ->baseUrl($this->baseUrl.$this->prefix)
                ->withToken($token)
                ->acceptJson()
                ->timeout($this->timeout)
                ->retry(2, 400, fn ($e) => $e instanceof RequestException && $e->response->serverError())
                ->get($path, array_filter($query, fn ($v) => $v !== null && $v !== ''))
                ->throw();
        } catch (RequestException $e) {
            $status = $e->response?->status();
            throw new RuntimeException(match (true) {
                $status === 401 => 'The session expired. Ask the person to refresh the page.',
                $status === 403, $status === 404 => 'Not found or not available to this user.',
                default => "RightAlly API error ({$status}).",
            }, (int) $status, $e);
        }

        $json = $response->json();

        return is_array($json) ? ($json['data'] ?? $json) : [];
    }
}
