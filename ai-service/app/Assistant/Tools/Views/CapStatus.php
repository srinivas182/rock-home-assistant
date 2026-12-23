<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Tools\ToolResult;
use Illuminate\Database\Query\Builder;

/**
 * Cap progress for one agent: cap year dates, amount paid toward the cap,
 * the plan's cap amount and what is left.
 */
final class CapStatus extends ViewQueryTool
{
    public function name(): string
    {
        return 'cap_status';
    }

    public function description(): string
    {
        return 'Cap progress for an agent: cap start and reset dates, amount paid toward the cap this cap year, '
            .'the plan cap amount and the amount left. Agents get their own; admins and staff pass an agent id.';
    }

    public function capability(): Capability
    {
        return Capability::Payouts;
    }

    public function roles(): array
    {
        return self::internalRoles();
    }

    public function inputSchema(): array
    {
        return self::schema(self::agentParam());
    }

    protected function query(Actor $actor, array $input): Builder
    {
        return $this->scope($this->view('ai_v_agents'), $actor, $input)
            ->select(['agent_id', 'agent_code', 'first_name', 'last_name', 'plan_id', 'cap_start_date',
                'cap_expiry_date', 'capped_at', 'cap_paid_so_far', 'post_cap_paid_so_far', 'after_cap_amount']);
    }

    public function run(Actor $actor, array $input): ToolResult
    {
        if ($actor->role !== Role::Agent && empty($input['agent'])) {
            return ToolResult::error('Ask which agent (for example RA000214).', $this->sourceLabel());
        }
        $result = parent::run($actor, $input);
        if ($result->isError() || empty($result->data['rows'])) {
            return $result;
        }

        $agent = $result->data['rows'][0];
        $plan = $agent['plan_id']
            ? (array) ($this->view('ai_v_plans')->where('plan_id', $agent['plan_id'])->first(['plan_name', 'cap_amount', 'post_cap_fee']) ?? [])
            : [];
        $cap = isset($plan['cap_amount']) ? (float) $plan['cap_amount'] : null;
        $paid = (float) ($agent['cap_paid_so_far'] ?? 0);

        return new ToolResult(
            data: array_merge($agent, [
                'plan' => $plan['plan_name'] ?? null,
                'cap_amount' => $cap,
                'post_cap_fee' => $plan['post_cap_fee'] ?? null,
                'remaining_to_cap' => $cap !== null ? max(0, round($cap - $paid, 2)) : null,
                'capped' => $cap !== null && $paid >= $cap,
            ]),
            source: $this->sourceLabel(),
            rowCount: 1,
            sql: $result->sql,
        );
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · cap status';
    }
}
