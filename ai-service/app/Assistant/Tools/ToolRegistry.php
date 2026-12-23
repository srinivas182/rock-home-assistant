<?php

namespace App\Assistant\Tools;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Identity\Actor;

/**
 * All tools, and the subset a given actor may use.
 */
class ToolRegistry
{
    /** @var array<string, Tool> */
    private array $tools = [];

    public function __construct(private readonly AccessPolicy $policy) {}

    public function register(Tool $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    /**
     * @return array<string, Tool>
     */
    public function forActor(Actor $actor): array
    {
        $capabilities = $this->policy->capabilitiesFor($actor);

        return array_filter($this->tools, function (Tool $tool) use ($actor, $capabilities) {
            if (! in_array($actor->role, $tool->roles(), true)) {
                return false;
            }
            if (! in_array($tool->capability(), $capabilities, true)) {
                return false;
            }
            // Mobile API tools need the user's mobile token (staff have none).
            if ($tool instanceof Api\MobileApiTool && $actor->mobileToken === null) {
                return false;
            }

            return true;
        });
    }

    /**
     * Tool definitions in Messages API format.
     *
     * @param  array<string, Tool>  $tools
     */
    public function definitions(array $tools): array
    {
        return array_values(array_map(fn (Tool $t) => [
            'name' => $t->name(),
            'description' => $t->description(),
            'input_schema' => $t->inputSchema(),
        ], $tools));
    }

    public function find(string $name): ?Tool
    {
        return $this->tools[$name] ?? null;
    }

    /** @return array<string, Tool> */
    public function all(): array
    {
        return $this->tools;
    }
}
