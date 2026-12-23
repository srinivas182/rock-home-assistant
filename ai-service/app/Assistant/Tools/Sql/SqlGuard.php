<?php

namespace App\Assistant\Tools\Sql;

/**
 * Checks a model-written query before it runs.
 *
 * Accepts exactly one SELECT (or WITH ... SELECT) statement that reads only
 * from the allowed ai_v_* views. Rejects comments, multiple statements,
 * writes, locks, sleeps, file access, variables, system schemas and any
 * qualified table names. Wraps the query in an outer LIMIT.
 *
 * This is defence in depth: the MariaDB user it runs as (ai_ro) can only
 * SELECT from the views anyway and has a 5-second statement limit.
 */
final class SqlGuard
{
    private const FORBIDDEN = [
        'insert', 'update', 'delete', 'replace', 'merge', 'drop', 'alter', 'create', 'truncate', 'rename',
        'grant', 'revoke', 'call', 'execute', 'exec', 'prepare', 'deallocate', 'handler', 'lock', 'unlock',
        'load_file', 'outfile', 'dumpfile', 'into', 'sleep', 'benchmark', 'get_lock', 'release_lock',
        'set', 'use', 'show', 'describe', 'explain', 'analyze', 'optimize', 'repair', 'flush', 'kill',
        'shutdown', 'procedure', 'information_schema', 'performance_schema', 'mysql', 'sys', 'load', 'do',
        'sys_exec', 'sys_eval', 'master_pos_wait', 'found_rows', 'database', 'user', 'current_user',
        'session_user', 'system_user', 'version', 'connection_id', 'uuid_short', 'sequence', 'nextval',
        'lastval', 'setval', 'json_table', 'values',
    ];

    /**
     * @param  string[]  $allowedViews
     * @return string The query, wrapped with a row limit
     *
     * @throws UnsafeSql
     */
    public function check(string $sql, array $allowedViews, int $maxRows = 200): string
    {
        $sql = trim($sql);
        $sql = rtrim($sql, "; \t\n\r");

        if ($sql === '' || strlen($sql) > 4000) {
            throw new UnsafeSql('Query is empty or too long.');
        }
        if (str_contains($sql, ';')) {
            throw new UnsafeSql('Only one statement is allowed.');
        }
        if (preg_match('/--|#|\/\*|\*\//', $sql)) {
            throw new UnsafeSql('Comments are not allowed.');
        }
        if (str_contains($sql, '@') || str_contains($sql, '`')) {
            throw new UnsafeSql('Variables and quoted identifiers are not allowed.');
        }
        if (preg_match('/\\\\/', $sql)) {
            throw new UnsafeSql('Backslashes are not allowed.');
        }

        $code = $this->withoutStringLiterals($sql);

        if (! preg_match('/^\s*(select|with)\b/i', $code)) {
            throw new UnsafeSql('Only SELECT queries are allowed.');
        }

        $words = preg_split('/[^a-z0-9_]+/i', strtolower($code), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $word) {
            if (in_array($word, self::FORBIDDEN, true)) {
                throw new UnsafeSql("The word \"{$word}\" is not allowed in a query.");
            }
        }
        if (preg_match('/\bfor\s+(update|share)\b/i', $code)) {
            throw new UnsafeSql('Locking reads are not allowed.');
        }
        if (preg_match('/[a-z0-9_]\s*\.\s*[a-z_][a-z0-9_]*\s*\.\s*/i', $code)) {
            throw new UnsafeSql('Database-qualified names are not allowed.');
        }

        // Common table expression names are allowed as sources too.
        preg_match_all('/(?:\bwith\b|,)\s*([a-z_][a-z0-9_]*)\s+as\s*\(/i', $code, $cte);
        $cteNames = array_map('strtolower', $cte[1] ?? []);

        preg_match_all('/\b(?:from|join)\s+([a-z_][a-z0-9_]*)(\s*\.\s*[a-z_][a-z0-9_]*)?/i', $code, $m, PREG_SET_ORDER);
        if ($m === [] && ! preg_match('/\bfrom\s*\(/i', $code)) {
            throw new UnsafeSql('The query must read from one of the views.');
        }
        foreach ($m as $match) {
            if (! empty($match[2])) {
                throw new UnsafeSql('Qualified table names are not allowed.');
            }
            $source = strtolower($match[1]);
            if (in_array($source, $cteNames, true)) {
                continue;
            }
            if (! in_array($source, $allowedViews, true)) {
                throw new UnsafeSql("\"{$source}\" is not one of the views you may query.");
            }
        }

        // Comma joins: FROM a, b
        if (preg_match_all('/\bfrom\s+[a-z_][a-z0-9_]*(?:\s+(?:as\s+)?[a-z_][a-z0-9_]*)?\s*,\s*([a-z_][a-z0-9_]*)/i', $code, $comma)) {
            foreach ($comma[1] as $source) {
                $source = strtolower($source);
                if (! in_array($source, $allowedViews, true) && ! in_array($source, $cteNames, true)) {
                    throw new UnsafeSql("\"{$source}\" is not one of the views you may query.");
                }
            }
        }

        $maxRows = max(1, min(1000, $maxRows));

        return "SELECT * FROM ({$sql}) AS ai_q LIMIT {$maxRows}";
    }

    /**
     * Replace the contents of '...' and "..." literals so keyword checks only
     * see SQL code, not search text. Doubled quotes inside literals are kept.
     */
    private function withoutStringLiterals(string $sql): string
    {
        if (substr_count($sql, "'") % 2 !== 0 || substr_count($sql, '"') % 2 !== 0) {
            throw new UnsafeSql('Unbalanced quotes.');
        }

        return preg_replace(["/'(?:[^']|'')*'/", '/"(?:[^"]|"")*"/'], ["''", '""'], $sql) ?? $sql;
    }
}
