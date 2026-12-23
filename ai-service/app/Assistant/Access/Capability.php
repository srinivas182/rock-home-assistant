<?php

namespace App\Assistant\Access;

/**
 * Areas of data a person can ask about. Every tool belongs to exactly one.
 */
enum Capability: string
{
    case Dashboard = 'dashboard';
    case Transactions = 'transactions';
    case Agents = 'agents';
    case Earnings = 'earnings';
    case Payouts = 'payouts';
    case Leads = 'leads';
    case OpenQuestions = 'open_questions';
    case Knowledge = 'knowledge';

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => 'Dashboard figures',
            self::Transactions => 'Transactions',
            self::Agents => 'Agent directory',
            self::Earnings => 'Earnings and revenue share',
            self::Payouts => 'Payouts, caps and deductions',
            self::Leads => 'Leads and support tickets',
            self::OpenQuestions => 'Open questions',
            self::Knowledge => 'Knowledge base',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Dashboard => 'GCI, net income, active agents, gains and losses',
            self::Transactions => 'Closings, prices, sides, fees',
            self::Agents => 'Status, plan, sponsor, licence expiry',
            self::Earnings => 'Commission, revenue share, bonuses',
            self::Payouts => 'Withdrawals, wallet, cap progress, fees',
            self::Leads => 'Website leads, open and closed tickets',
            self::OpenQuestions => 'Any read-only question across the views',
            self::Knowledge => 'Documents and FAQs for the person\'s audience',
        };
    }

    /** Capabilities shown as switches in the back office (knowledge is always on). */
    public static function configurable(): array
    {
        return array_values(array_filter(self::cases(), fn ($c) => $c !== self::Knowledge));
    }
}
