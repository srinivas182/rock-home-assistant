<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Identity\Actor;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolResult;
use RuntimeException;

/**
 * Base class for tools backed by one mobile API endpoint.
 *
 * Subclasses declare the path, the query parameters the model may pass and a
 * description. Only declared parameters are forwarded.
 */
abstract class MobileApiTool implements Tool
{
    public const PERIODS = ['1w', 'lm', '1y', 'mtd', 'qtd', 'ytd', 'all'];

    public function __construct(protected readonly MobileApiClient $client) {}

    abstract protected function path(array $input): string;

    /** @return array<string, array> JSON Schema properties */
    abstract protected function parameters(): array;

    abstract protected function sourceLabel(): string;

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => (object) $this->parameters(), 'additionalProperties' => false];
    }

    public function run(Actor $actor, array $input): ToolResult
    {
        if ($actor->mobileToken === null) {
            return ToolResult::error('Live dashboard data is not available for this user.');
        }

        $query = array_intersect_key($input, $this->parameters());
        $query = $this->prepare($actor, $query);

        try {
            $data = $this->client->get($actor->mobileToken, $this->path($input), $query);
        } catch (RuntimeException $e) {
            return ToolResult::error($e->getMessage(), $this->sourceLabel());
        }

        $data = $this->shape($actor, $data);

        return new ToolResult(
            data: self::trim($data),
            source: $this->sourceLabel(),
            rowCount: isset($data['items']) && is_array($data['items']) ? count($data['items']) : null,
        );
    }

    /** Hook to adjust or validate query parameters. */
    protected function prepare(Actor $actor, array $query): array
    {
        if (isset($query['limit'])) {
            $query['limit'] = max(1, min(50, (int) $query['limit']));
        }

        return $query;
    }

    /** Hook to drop fields before the result is used. */
    protected function shape(Actor $actor, array $data): array
    {
        return $data;
    }

    protected static function period(): array
    {
        return ['type' => 'string', 'enum' => self::PERIODS, 'description' => '1w last 7 days, lm last month, 1y last 12 months, mtd month to date (default), qtd, ytd, all'];
    }

    protected static function date(string $what): array
    {
        return ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => $what.' date, YYYY-MM-DD'];
    }

    protected static function paging(): array
    {
        return [
            'page' => ['type' => 'integer', 'minimum' => 1],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
        ];
    }

    /**
     * Keep results small enough for the model: long lists cut to 50 items,
     * long strings to 500 characters.
     */
    protected static function trim(mixed $value, int $depth = 0): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value) && count($value) > 50) {
                $value = array_slice($value, 0, 50);
                $value[] = ['note' => 'List cut to 50 items. Narrow the question or use paging.'];
            }

            return array_map(fn ($v) => self::trim($v, $depth + 1), $value);
        }
        if (is_string($value) && mb_strlen($value) > 500) {
            return mb_substr($value, 0, 500).'…';
        }

        return $value;
    }
}
