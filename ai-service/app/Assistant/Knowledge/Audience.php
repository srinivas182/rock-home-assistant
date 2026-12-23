<?php

namespace App\Assistant\Knowledge;

use App\Assistant\Identity\Role;

/**
 * Who may read a piece of knowledge.
 */
enum Audience: string
{
    case Public = 'public';
    case Agents = 'agents';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public',
            self::Agents => 'Agents',
            self::Internal => 'Internal',
        };
    }

    /** @return string[] audiences a role may read */
    public static function readableBy(Role $role): array
    {
        return match ($role) {
            Role::Visitor => [self::Public->value],
            Role::Agent => [self::Public->value, self::Agents->value],
            Role::Admin, Role::Staff => [self::Public->value, self::Agents->value, self::Internal->value],
        };
    }

    public static function options(): array
    {
        return [self::Public->value => 'Public (website)', self::Agents->value => 'Agents', self::Internal->value => 'Internal (admin and staff)'];
    }
}
