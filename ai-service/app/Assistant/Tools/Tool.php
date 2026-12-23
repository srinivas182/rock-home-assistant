<?php

namespace App\Assistant\Tools;

use App\Assistant\Access\Capability;
use App\Assistant\Identity\Actor;
use App\Assistant\Identity\Role;

/**
 * Something the assistant can call to get data.
 *
 * Tools enforce their own row scope (an agent tool only ever reads that
 * agent's rows); the registry decides who may call them at all.
 */
interface Tool
{
    /** Name the model calls, snake_case. */
    public function name(): string;

    /** One or two sentences telling the model when to use it. */
    public function description(): string;

    /** JSON Schema for the input object. */
    public function inputSchema(): array;

    public function capability(): Capability;

    /** @return Role[] Roles that may ever use this tool. */
    public function roles(): array;

    public function run(Actor $actor, array $input): ToolResult;
}
