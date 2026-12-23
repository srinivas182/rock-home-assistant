<?php

namespace App\Assistant\Tools\Sql;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Tools\Tool;
use App\Assistant\Tools\ToolResult;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Lets admins (and staff with report or finance access) ask questions the
 * fixed tools do not cover. Claude writes one read-only SELECT over the views
 * the person may see; SqlGuard checks it; it runs as ai_ro with a row limit.
 */
final class OpenQuestionQuery implements Tool
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly SqlGuard $guard,
        private readonly AccessPolicy $policy,
    ) {}

    public function name(): string
    {
        return 'run_read_only_query';
    }

    public function description(): string
    {
        return 'Run ONE read-only MariaDB SELECT over the ai_v_* views when no other tool answers the question. '
            .'Use only views and columns from the catalog in the system prompt. Aggregate where you can (SUM, COUNT, GROUP BY) '
            .'instead of pulling many rows. No comments, variables or semicolons. Results are limited to 200 rows.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [
                'sql' => ['type' => 'string', 'description' => 'A single SELECT statement'],
                'purpose' => ['type' => 'string', 'description' => 'One line: what this query answers'],
            ],
            'required' => ['sql'],
            'additionalProperties' => false,
        ];
    }

    public function capability(): Capability
    {
        return Capability::OpenQuestions;
    }

    public function roles(): array
    {
        return [Role::Admin, Role::Staff];
    }

    /** Views this actor may query. */
    public function viewsFor(Actor $actor): array
    {
        return ViewCatalog::allowedFor($this->policy->capabilitiesFor($actor));
    }

    public function run(Actor $actor, array $input): ToolResult
    {
        $views = $this->viewsFor($actor);
        $maxRows = (int) config('assistant.readonly.max_rows', 200);

        try {
            $sql = $this->guard->check((string) ($input['sql'] ?? ''), $views, $maxRows);
        } catch (UnsafeSql $e) {
            return new ToolResult(['error' => 'Query refused: '.$e->getMessage()], 'Query check', sql: (string) ($input['sql'] ?? ''));
        }

        try {
            $connection = $this->db->connection(config('assistant.readonly.connection', 'readonly'));
            $timeout = (int) config('assistant.readonly.statement_timeout_seconds', 5);
            $driver = $connection->getDriverName();
            $statement = in_array($driver, ['mysql', 'mariadb'], true)
                ? "SET STATEMENT max_statement_time={$timeout} FOR {$sql}"
                : $sql;
            $rows = array_map(fn ($r) => (array) $r, $connection->select($statement));
        } catch (Throwable $e) {
            report($e);

            return new ToolResult(['error' => 'The query failed. Check the view and column names and try a simpler query.'], 'Read-only query', sql: $sql);
        }

        return new ToolResult(
            data: ['rows' => $rows, 'row_count' => count($rows), 'limited_to' => $maxRows],
            source: 'Read-only query · '.mb_substr((string) ($input['purpose'] ?? 'custom question'), 0, 80),
            rowCount: count($rows),
            sql: $sql,
        );
    }
}
