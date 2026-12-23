<?php

namespace App\Assistant\Access;

use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Models\AccessRule;
use Illuminate\Support\Facades\Cache;

/**
 * Decides which capabilities a verified actor has.
 *
 * Rules are stored per subject: "admin", "agent", or "flag:<permission>" for a
 * RightAlly staff permission. A staff member gets a capability when ANY of
 * their permission flags allows it. Agents never get open questions, whatever
 * is stored, and their data is always limited to themselves and their
 * downline by the tools, not by this class.
 */
class AccessPolicy
{
    /** Default rules seeded on first install. */
    public const DEFAULT_RULES = [
        'admin' => ['dashboard', 'transactions', 'agents', 'earnings', 'payouts', 'leads', 'open_questions'],
        'agent' => ['dashboard', 'transactions', 'agents', 'earnings', 'payouts', 'leads'],
        'flag:dashboard' => ['dashboard'],
        'flag:transactions' => ['transactions'],
        'flag:agentView' => ['agents'],
        'flag:earningsView' => ['earnings'],
        'flag:payoutsView' => ['payouts'],
        'flag:financeView' => ['dashboard', 'transactions', 'earnings', 'payouts', 'open_questions'],
        'flag:reportSales' => ['transactions', 'open_questions'],
        'flag:reportAgent' => ['agents', 'open_questions'],
        'flag:operationsView' => ['dashboard', 'transactions', 'agents', 'leads'],
        'flag:supportView' => ['agents', 'leads'],
        'flag:marketingView' => ['leads'],
    ];

    /**
     * @return Capability[]
     */
    public function capabilitiesFor(Actor $actor): array
    {
        if ($actor->role === Role::Visitor) {
            return [Capability::Knowledge];
        }

        $rules = $this->rules();
        $granted = [Capability::Knowledge->value => true];

        $subjects = match ($actor->role) {
            Role::Admin => ['admin'],
            Role::Agent => ['agent'],
            Role::Staff => array_map(fn ($p) => 'flag:'.$p, $actor->staffPermissions),
            default => [],
        };

        foreach ($subjects as $subject) {
            foreach ($rules[$subject] ?? [] as $capability => $allowed) {
                if ($allowed) {
                    $granted[$capability] = true;
                }
            }
        }

        if ($actor->role === Role::Agent) {
            unset($granted[Capability::OpenQuestions->value]);
        }

        return array_values(array_filter(array_map(
            fn ($c) => Capability::tryFrom($c),
            array_keys($granted)
        )));
    }

    public function allows(Actor $actor, Capability $capability): bool
    {
        return in_array($capability, $this->capabilitiesFor($actor), true);
    }

    /**
     * @return array<string, array<string, bool>> subject => capability => allowed
     */
    public function rules(): array
    {
        return Cache::remember('assistant.access_rules', 60, function () {
            $rows = AccessRule::query()->get(['subject', 'capability', 'allowed']);
            if ($rows->isEmpty()) {
                return $this->defaultsAsMatrix();
            }
            $matrix = [];
            foreach ($rows as $row) {
                $matrix[$row->subject][$row->capability] = (bool) $row->allowed;
            }

            return $matrix;
        });
    }

    public function save(string $subject, string $capability, bool $allowed): void
    {
        AccessRule::query()->updateOrCreate(
            ['subject' => $subject, 'capability' => $capability],
            ['allowed' => $allowed]
        );
        Cache::forget('assistant.access_rules');
    }

    public function seedDefaults(): void
    {
        foreach ($this->defaultsAsMatrix() as $subject => $caps) {
            foreach ($caps as $capability => $allowed) {
                AccessRule::query()->firstOrCreate(
                    ['subject' => $subject, 'capability' => $capability],
                    ['allowed' => $allowed]
                );
            }
        }
        Cache::forget('assistant.access_rules');
    }

    private function defaultsAsMatrix(): array
    {
        $matrix = [];
        foreach (self::DEFAULT_RULES as $subject => $caps) {
            foreach (Capability::configurable() as $capability) {
                $matrix[$subject][$capability->value] = in_array($capability->value, $caps, true);
            }
        }

        return $matrix;
    }
}
