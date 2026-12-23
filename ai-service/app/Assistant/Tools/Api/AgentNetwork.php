<?php

namespace App\Assistant\Tools\Api;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;
use App\Assistant\Settings\SettingsRepository;

/**
 * GET {rightally}/api/mobile/v1/agent/network[/members/{id}]
 *
 * The API returns 404 for anyone outside the agent's tree. On top of that the
 * back office settings can limit agents to direct recruits and hide each
 * downline agent's total earnings.
 */
final class AgentNetwork extends MobileApiTool
{
    public function __construct(MobileApiClient $client, private readonly SettingsRepository $settings)
    {
        parent::__construct($client);
    }

    public function name(): string
    {
        return 'agent_network';
    }

    public function description(): string
    {
        return "The signed-in agent's downline: who they recruited, at every level by drilling down with memberId, "
            .'with status, plan, join date and recruit counts. Never shows anyone outside their tree.';
    }

    public function capability(): Capability
    {
        return Capability::Agents;
    }

    public function roles(): array
    {
        return [Role::Agent];
    }

    protected function path(array $input): string
    {
        return '/agent/network';
    }

    protected function parameters(): array
    {
        return array_merge(self::paging(), [
            'status' => ['type' => 'string', 'enum' => ['active', 'inactive', 'not_with_company', 'all']],
            'q' => ['type' => 'string', 'description' => 'Name or agent id'],
            'memberId' => ['type' => 'string', 'description' => 'List the direct recruits of this downline agent (drill down a level)'],
        ]);
    }

    protected function prepare(Actor $actor, array $query): array
    {
        $query = parent::prepare($actor, $query);
        if (! $this->settings->get('agents.downline_all_levels') && isset($query['memberId'])) {
            $requested = (int) preg_replace('/\D/', '', (string) $query['memberId']);
            if ($requested !== $actor->id) {
                unset($query['memberId']);
            }
        }

        return $query;
    }

    protected function shape(Actor $actor, array $data): array
    {
        if ($this->settings->get('agents.downline_earnings_visible')) {
            return $data;
        }
        array_walk_recursive($data, function (&$value, $key) {
            if (is_string($key) && in_array(strtolower($key), ['earnings', 'totalearnings', 'total_earning', 'total_earnings'], true)) {
                $value = null;
            }
        });

        return $data;
    }

    protected function sourceLabel(): string
    {
        return 'Agent network API · own downline';
    }
}
