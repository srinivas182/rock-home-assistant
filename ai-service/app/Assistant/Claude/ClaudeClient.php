<?php

namespace App\Assistant\Claude;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

/**
 * Thin client for the Claude Messages API with tool use.
 *
 * Retries rate limits and overloads with backoff. The system prompt is sent
 * with cache_control so repeated questions in a conversation are cheaper.
 */
class ClaudeClient
{
    public function __construct(
        private readonly Http $http,
        private readonly array $config,
    ) {}

    /**
     * @param  array<int, array>  $messages  Messages API format
     * @param  array<int, array>  $tools  Tool definitions (name, description, input_schema)
     */
    public function send(string $model, string $system, array $messages, array $tools = [], ?int $maxTokens = null, bool $allowTools = true): ClaudeResult
    {
        if (empty($this->config['api_key'])) {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set.');
        }

        $payload = [
            'model' => $model,
            'max_tokens' => $maxTokens ?? (int) $this->config['max_tokens'],
            'system' => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'messages' => $messages,
        ];
        if ($tools !== []) {
            $payload['tools'] = $tools;
            if (! $allowTools) {
                // Final round: tools stay defined (earlier turns reference them) but none may be called.
                $payload['tool_choice'] = ['type' => 'none'];
            }
        }

        try {
            $response = $this->http
                ->baseUrl(rtrim($this->config['base_url'], '/'))
                ->withHeaders([
                    'x-api-key' => $this->config['api_key'],
                    'anthropic-version' => $this->config['version'],
                ])
                ->acceptJson()
                ->timeout((int) $this->config['timeout'])
                ->retry(3, function (int $attempt) {
                    return $attempt * 1500;
                }, function ($exception) {
                    return $exception instanceof RequestException
                        && in_array($exception->response->status(), [429, 500, 502, 503, 529], true);
                })
                ->post('/v1/messages', $payload)
                ->throw();
        } catch (RequestException $e) {
            $status = $e->response?->status();
            throw new RuntimeException("Claude API error ({$status}).", 0, $e);
        }

        return ClaudeResult::fromResponse($response->json());
    }

    /**
     * Cost in US dollars for a result, from config('assistant.claude.pricing').
     */
    public function cost(ClaudeResult $result, string $model): float
    {
        $price = $this->config['pricing'][$model] ?? $this->config['pricing'][$result->model] ?? ['input' => 0, 'output' => 0];

        return round(($result->inputTokens * $price['input'] + $result->outputTokens * $price['output']) / 1_000_000, 5);
    }
}
