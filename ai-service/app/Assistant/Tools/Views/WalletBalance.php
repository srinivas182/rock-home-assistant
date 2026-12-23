<?php

namespace App\Assistant\Tools\Views;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use Illuminate\Database\Query\Builder;

final class WalletBalance extends ViewQueryTool
{
    public function name(): string
    {
        return 'wallet_balance';
    }

    public function description(): string
    {
        return 'Current wallet balances for an agent.';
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
        return $this->scope($this->view('ai_v_wallets'), $actor, $input);
    }

    protected function sourceLabel(): string
    {
        return 'Read-only view · wallet';
    }
}
