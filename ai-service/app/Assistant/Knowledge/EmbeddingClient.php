<?php

namespace App\Assistant\Knowledge;

use Illuminate\Http\Client\Factory as Http;
use RuntimeException;

/**
 * Turns text into vectors with Voyage AI (recommended by Anthropic).
 * Only knowledge base text is sent; never platform data.
 */
class EmbeddingClient
{
    public function __construct(private readonly Http $http, private readonly array $config) {}

    public function enabled(): bool
    {
        return ! empty($this->config['api_key']);
    }

    public function dimensions(): int
    {
        return (int) $this->config['dimensions'];
    }

    /**
     * @param  string[]  $texts
     * @return array<int, float[]>
     */
    public function embed(array $texts, string $inputType = 'document'): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('VOYAGE_API_KEY is not set.');
        }
        $vectors = [];
        foreach (array_chunk($texts, 64) as $batch) {
            $response = $this->http
                ->withToken($this->config['api_key'])
                ->acceptJson()
                ->timeout(60)
                ->retry(3, 1000, throw: false)
                ->post(rtrim($this->config['base_url'], '/').'/embeddings', [
                    'input' => array_values($batch),
                    'model' => $this->config['model'],
                    'input_type' => $inputType,
                    'output_dimension' => $this->dimensions(),
                ]);
            if (! $response->successful()) {
                throw new RuntimeException('Embedding service error ('.$response->status().').');
            }
            foreach ($response->json('data', []) as $row) {
                $vectors[] = array_map('floatval', $row['embedding']);
            }
        }

        return $vectors;
    }
}
