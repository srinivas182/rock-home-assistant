<?php

namespace Tests\Unit;

use App\Assistant\Tools\Sql\SqlGuard;
use App\Assistant\Tools\Sql\UnsafeSql;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SqlGuardTest extends TestCase
{
    private const VIEWS = ['ai_v_agents', 'ai_v_transactions', 'ai_v_earnings'];

    #[DataProvider('allowed')]
    public function test_safe_queries_pass_and_get_a_limit(string $sql): void
    {
        $checked = (new SqlGuard)->check($sql, self::VIEWS, 200);

        $this->assertStringStartsWith('SELECT * FROM (', $checked);
        $this->assertStringEndsWith('LIMIT 200', $checked);
    }

    public static function allowed(): array
    {
        return [
            ['SELECT state, COUNT(*) AS deals, SUM(gross_commission) FROM ai_v_transactions WHERE closing_date >= \'2026-10-01\' GROUP BY state ORDER BY deals DESC'],
            ['select a.agent_code, sum(e.amount) from ai_v_agents a join ai_v_earnings e on e.agent_id = a.agent_id group by a.agent_code;'],
            ['WITH q4 AS (SELECT agent_id FROM ai_v_transactions WHERE closing_date >= \'2026-10-01\') SELECT COUNT(*) FROM ai_v_agents WHERE agent_id NOT IN (SELECT agent_id FROM q4)'],
            ["SELECT first_name FROM ai_v_agents WHERE first_name LIKE '%drop table%'"],
        ];
    }

    #[DataProvider('refused')]
    public function test_unsafe_queries_are_refused(string $sql): void
    {
        $this->expectException(UnsafeSql::class);
        (new SqlGuard)->check($sql, self::VIEWS);
    }

    public static function refused(): array
    {
        return [
            'insert' => ['INSERT INTO ai_v_agents VALUES (1)'],
            'update in select' => ['SELECT 1 FROM ai_v_agents; UPDATE member SET status = 1'],
            'comment' => ['SELECT * FROM ai_v_agents -- hide'],
            'block comment' => ['SELECT /* x */ * FROM ai_v_agents'],
            'base table' => ['SELECT * FROM member'],
            'qualified base table' => ['SELECT * FROM apphomerockone.member'],
            'qualified via join' => ['SELECT * FROM ai_v_agents a JOIN apphomerockone.member m ON 1=1'],
            'comma join to base table' => ['SELECT * FROM ai_v_agents, member'],
            'assistant own table' => ['SELECT * FROM conversations'],
            'view not granted' => ['SELECT * FROM ai_v_leads'],
            'sleep' => ['SELECT SLEEP(10) FROM ai_v_agents'],
            'benchmark' => ['SELECT BENCHMARK(1000000, MD5(1)) FROM ai_v_agents'],
            'outfile' => ["SELECT * FROM ai_v_agents INTO OUTFILE '/tmp/x'"],
            'information schema' => ['SELECT * FROM information_schema.tables'],
            'variables' => ['SELECT @@version FROM ai_v_agents'],
            'load_file' => ["SELECT LOAD_FILE('/etc/passwd') FROM ai_v_agents"],
            'locking read' => ['SELECT * FROM ai_v_agents FOR UPDATE'],
            'union to base table' => ['SELECT agent_id FROM ai_v_agents UNION SELECT password FROM admin'],
            'backticks' => ['SELECT * FROM `member`'],
            'unbalanced quote' => ["SELECT * FROM ai_v_agents WHERE first_name = 'x"],
            'not select' => ['SHOW TABLES'],
            'empty' => ['   '],
        ];
    }
}
