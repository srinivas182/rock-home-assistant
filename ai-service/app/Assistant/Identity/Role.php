<?php

namespace App\Assistant\Identity;

/**
 * Who is asking. Visitors are anonymous website users.
 */
enum Role: string
{
    case Admin = 'admin';
    case Staff = 'staff';
    case Agent = 'agent';
    case Visitor = 'visitor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Staff => 'Staff',
            self::Agent => 'Agent',
            self::Visitor => 'Website visitor',
        };
    }

    public function isInternal(): bool
    {
        return $this !== self::Visitor;
    }
}
