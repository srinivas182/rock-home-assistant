<?php

namespace App\Assistant\Tools\Sql;

use App\Assistant\Access\Capability;

/**
 * The read-only views the assistant may query, their columns, and the
 * capability a person needs to query each one. Kept in step with
 * deploy/sql/02_readonly_views.sql.
 */
final class ViewCatalog
{
    public const VIEWS = [
        'ai_v_agents' => [
            'capability' => Capability::Agents,
            'about' => 'One row per agent (member).',
            'columns' => 'agent_id, agent_code, first_name, last_name, email, phone, status (Active|Inactive|Suspend|Block), agent_rank, agent_type, member_role, plan_id, signup_package, sponsor_id, co_sponsor_id, team_name, team_type, office_location, is_recruiter, hide_recruiters, total_downline, joined_at, activated_at, deactivated_at, anniversary_date, license_expiry, cap_start_date, cap_expiry_date, capped_at, cap_paid_so_far, post_cap_paid_so_far, after_cap_amount, total_earning, paid_so_far, is_trial, trial_end_date',
        ],
        'ai_v_transactions' => [
            'capability' => Capability::Transactions,
            'about' => 'Closed deals, reversed deals excluded. agent_id = the agent on the deal.',
            'columns' => 'transaction_id, order_code, agent_id, closing_date, property_price, gross_commission, transaction_type, listing_side (0/1), selling_side (0/1), city, state, country, status, payout_status, brokermint_status, brokerage_transaction_fee, admin_charges, bonus_amount, deduction_amount, buyer_rebate, is_referral, is_split, buyer_name, seller_name, property_address, recorded_at',
        ],
        'ai_v_earnings' => [
            'capability' => Capability::Earnings,
            'about' => 'Earnings lines: commission, revenue share by level, bonuses. Reversals excluded.',
            'columns' => 'earning_id, agent_id, transaction_ref, earning_type, amount, bonus_amount, deduction_amount, status (Paid|Pending|Hold), level, from_agent_id, earned_at, closing_date',
        ],
        'ai_v_cap_ledger' => [
            'capability' => Capability::Payouts,
            'about' => 'Amounts counted toward each agent\'s cap, per transaction.',
            'columns' => 'entry_id, agent_id, transaction_ref, amount, entry_type, closing_date, recorded_at',
        ],
        'ai_v_deductions' => [
            'capability' => Capability::Payouts,
            'about' => 'Deductions taken from transactions.',
            'columns' => 'deduction_id, agent_id, transaction_id, order_code, deduction_type, amount, currency, month_key (YYYY-MM), created_at',
        ],
        'ai_v_withdrawals' => [
            'capability' => Capability::Payouts,
            'about' => 'Payout requests.',
            'columns' => 'withdrawal_id, agent_id, amount, admin_charge, tax, net_paid, payment_mode, status (Paid|Un-Paid|Hold|Failed), requested_at, paid_at',
        ],
        'ai_v_wallets' => [
            'capability' => Capability::Payouts,
            'about' => 'Wallet balances.',
            'columns' => 'agent_id, wallet_type, balance',
        ],
        'ai_v_invoices' => [
            'capability' => Capability::Payouts,
            'about' => 'Monthly fee invoices.',
            'columns' => 'invoice_row_id, agent_id, invoice_number, amount_paid_as_stored, amount_due, status, is_paid, period_start, period_end, paid_at, invoice_date',
        ],
        'ai_v_plans' => [
            'capability' => Capability::Knowledge,
            'about' => 'Membership plans and fees.',
            'columns' => 'plan_id, plan_name, joining_fee, monthly_fee, cap_amount, transaction_fee, post_cap_fee, after_cap_fee, status',
        ],
        'ai_v_leads' => [
            'capability' => Capability::Leads,
            'about' => 'Website recruiting leads.',
            'columns' => 'lead_id, first_name, last_name, email, phone, licensed, location, source, status (new|contacted|converted|discarded), created_at',
        ],
        'ai_v_tickets' => [
            'capability' => Capability::Leads,
            'about' => 'Agent support tickets.',
            'columns' => 'ticket_id, agent_id, category_id, title, status (open|processing|closed), created_at, updated_at',
        ],
        'ai_v_events' => [
            'capability' => Capability::Knowledge,
            'about' => 'Office events and trainings.',
            'columns' => 'event_id, title, start_date, end_date, start_time, end_time, mode, location, office_location',
        ],
    ];

    /**
     * @param  Capability[]  $capabilities
     * @return string[] view names
     */
    public static function allowedFor(array $capabilities): array
    {
        return array_keys(array_filter(self::VIEWS, fn ($v) => in_array($v['capability'], $capabilities, true)));
    }

    /** Human-readable catalog for the model, limited to the given views. */
    public static function describe(array $views): string
    {
        $lines = [];
        foreach ($views as $name) {
            $v = self::VIEWS[$name];
            $lines[] = "{$name}: {$v['about']} Columns: {$v['columns']}";
        }

        return implode("\n", $lines);
    }
}
