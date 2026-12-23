<?php

namespace Tests\Feature;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Access\Capability;
use App\Assistant\Tools\Sql\OpenQuestionQuery;
use App\Assistant\Tools\ToolRegistry;
use App\Assistant\Tools\Views\CapStatus;
use App\Assistant\Tools\Views\StaffTransactions;
use App\Assistant\Tools\Views\Withdrawals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccessAndViewToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createReadOnlyViews();
        $db = DB::connection(config('assistant.readonly.connection'));
        $db->table('ai_v_agents')->insert([
            ['agent_id' => '214', 'agent_code' => 'RA000214', 'first_name' => 'Maria', 'last_name' => 'Lopez', 'status' => 'Active', 'plan_id' => 1, 'cap_paid_so_far' => 9450, 'license_expiry' => now()->addDays(20)->toDateString()],
            ['agent_id' => '301', 'agent_code' => 'RA000301', 'first_name' => 'Kevin', 'last_name' => 'Wu', 'status' => 'Active', 'plan_id' => 1, 'cap_paid_so_far' => 12000, 'license_expiry' => null],
        ]);
        $db->table('ai_v_plans')->insert(['plan_id' => 1, 'plan_name' => 'Standard', 'cap_amount' => 12000, 'post_cap_fee' => 250]);
        $db->table('ai_v_withdrawals')->insert([
            ['withdrawal_id' => 1, 'agent_id' => '214', 'amount' => 500, 'net_paid' => 490, 'status' => 'Paid', 'requested_at' => '2026-11-02 10:00:00'],
            ['withdrawal_id' => 2, 'agent_id' => '301', 'amount' => 900, 'net_paid' => 880, 'status' => 'Paid', 'requested_at' => '2026-11-03 10:00:00'],
        ]);
        $db->table('ai_v_transactions')->insert([
            ['transaction_id' => 1, 'order_code' => 'A1', 'agent_id' => '214', 'closing_date' => '2026-11-10', 'property_price' => 450000, 'gross_commission' => 13500, 'state' => 'TX', 'buyer_name' => 'Ann Smith'],
            ['transaction_id' => 2, 'order_code' => 'B2', 'agent_id' => '301', 'closing_date' => '2026-11-12', 'property_price' => 300000, 'gross_commission' => 9000, 'state' => 'TX', 'buyer_name' => 'Bob Lee'],
        ]);
        app(AccessPolicy::class)->seedDefaults();
    }

    public function test_agent_cap_status_is_always_their_own_even_if_they_name_another_agent(): void
    {
        $result = app(CapStatus::class)->run($this->agent(214), ['agent' => 'RA000301']);

        $this->assertSame('214', $result->data['agent_id']);
        $this->assertEquals(2550.0, $result->data['remaining_to_cap']);
        $this->assertFalse($result->data['capped']);
    }

    public function test_admin_can_look_up_any_agent(): void
    {
        $result = app(CapStatus::class)->run($this->admin(), ['agent' => '000301']);

        $this->assertSame('301', $result->data['agent_id']);
        $this->assertTrue($result->data['capped']);
    }

    public function test_agent_withdrawals_only_return_their_rows(): void
    {
        $rows = app(Withdrawals::class)->run($this->agent(214), [])->data['rows'];

        $this->assertCount(1, $rows);
        $this->assertSame('214', $rows[0]['agent_id']);
    }

    public function test_staff_capabilities_come_from_their_permission_flags(): void
    {
        $policy = app(AccessPolicy::class);

        $finance = $policy->capabilitiesFor($this->staff(['financeView']));
        $support = $policy->capabilitiesFor($this->staff(['supportView']));

        $this->assertContains(Capability::Earnings, $finance);
        $this->assertContains(Capability::OpenQuestions, $finance);
        $this->assertNotContains(Capability::Earnings, $support);
        $this->assertNotContains(Capability::OpenQuestions, $support);
        $this->assertContains(Capability::Leads, $support);
    }

    public function test_agents_never_get_open_questions_even_if_a_rule_says_so(): void
    {
        $policy = app(AccessPolicy::class);
        $policy->save('agent', 'open_questions', true);

        $this->assertNotContains(Capability::OpenQuestions, $policy->capabilitiesFor($this->agent()));
        $this->assertArrayNotHasKey('run_read_only_query', app(ToolRegistry::class)->forActor($this->agent()));
    }

    public function test_staff_without_mobile_token_get_view_tools_not_api_tools(): void
    {
        $tools = app(ToolRegistry::class)->forActor($this->staff(['financeView']));

        $this->assertArrayHasKey('transactions_lookup', $tools);
        $this->assertArrayHasKey('run_read_only_query', $tools);
        $this->assertArrayNotHasKey('admin_transactions', $tools);
    }

    public function test_switching_off_an_area_removes_its_tools(): void
    {
        $policy = app(AccessPolicy::class);
        $policy->save('flag:financeView', 'transactions', false);

        $this->assertArrayNotHasKey('transactions_lookup', app(ToolRegistry::class)->forActor($this->staff(['financeView'])));
    }

    public function test_open_question_runs_safe_aggregate_and_refuses_unsafe(): void
    {
        $tool = app(OpenQuestionQuery::class);

        $ok = $tool->run($this->admin(), ['sql' => 'SELECT state, SUM(gross_commission) AS gci FROM ai_v_transactions GROUP BY state']);
        $this->assertEquals(22500, $ok->data['rows'][0]['gci']);

        $bad = $tool->run($this->admin(), ['sql' => 'SELECT * FROM users']);
        $this->assertStringStartsWith('Query refused', $bad->data['error']);
    }

    public function test_staff_open_questions_are_limited_to_their_views(): void
    {
        $tool = app(OpenQuestionQuery::class);
        $sales = $this->staff(['reportSales']);

        $this->assertContains('ai_v_transactions', $tool->viewsFor($sales));
        $this->assertNotContains('ai_v_earnings', $tool->viewsFor($sales));
        $this->assertArrayHasKey('error', $tool->run($sales, ['sql' => 'SELECT SUM(amount) FROM ai_v_earnings'])->data);
    }

    public function test_staff_transactions_lookup_filters_by_state(): void
    {
        $rows = app(StaffTransactions::class)->run($this->staff(['financeView']), ['state' => 'TX'])->data['rows'];

        $this->assertCount(2, $rows);
        $this->assertArrayNotHasKey('buyer_name', $rows[0]);
    }
}
