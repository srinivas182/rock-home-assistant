<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolResult;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Throwable;

/**
 * Base class for fixed, tested queries on the read-only ai_v_* views.
 *
 * Runs on the "readonly" connection (MariaDB user ai_ro: SELECT on the views
 * only, 5-second statement limit). For agents the agent_id filter is always
 * added here, from the verified actor, before the query runs.
 */
abstract class ViewQueryTool implements Tool
{
    public function __construct(protected readonly DatabaseManager $db) {}

    abstract protected function query(Actor $actor, array $input): Builder;

    abstract protected function sourceLabel(): string;

    public function run(Actor $actor, array $input): ToolResult
    {
        try {
            $builder = $this->query($actor, $input);
            $limit = (int) config('assistant.readonly.max_rows', 200);
            $rows = $builder->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
        } catch (Throwable $e) {
            report($e);

            return ToolResult::error('The data could not be read right now.', $this->sourceLabel());
        }

        return new ToolResult(
            data: ['rows' => $rows, 'row_count' => count($rows), 'limited_to' => $limit],
            source: $this->sourceLabel(),
            rowCount: count($rows),
            sql: $builder->toRawSql(),
        );
    }

    protected function connection(): ConnectionInterface
    {
        return $this->db->connection(config('assistant.readonly.connection', 'readonly'));
    }

    protected function view(string $name): Builder
    {
        return $this->connection()->table($name);
    }

    /**
     * Agents: always their own agent_id. Admin and staff: an optional agent
     * filter from the input (RA000214, 000214 or 214).
     */
    protected function scope(Builder $q, Actor $actor, array $input, string $column = 'agent_id'): Builder
    {
        if ($actor->role === Role::Agent) {
            return $q->where($column, (string) $actor->id);
        }
        if (! empty($input['agent'])) {
            $id = ltrim(preg_replace('/\D/', '', (string) $input['agent']), '0');

            return $q->where($column, $id === '' ? '-1' : $id);
        }

        return $q;
    }

    protected function dateRange(Builder $q, array $input, string $column): Builder
    {
        if (! empty($input['from'])) {
            $q->where($column, '>=', $input['from']);
        }
        if (! empty($input['to'])) {
            $q->where($column, '<=', $input['to'].' 23:59:59');
        }

        return $q;
    }

    protected static function agentParam(): array
    {
        return ['agent' => ['type' => 'string', 'description' => 'Agent id such as RA000214. Ignored for agents, who only see their own data.']];
    }

    protected static function dates(): array
    {
        return [
            'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
        ];
    }

    protected static function schema(array $properties): array
    {
        return ['type' => 'object', 'properties' => (object) $properties, 'additionalProperties' => false];
    }

    protected static function internalRoles(): array
    {
        return [Role::Admin, Role::Staff, Role::Agent];
    }
}
