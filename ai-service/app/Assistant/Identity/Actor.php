<?php

namespace App\Assistant\Identity;

/**
 * The verified person behind a request.
 *
 * Built only from a verified bridge token (internal users) or as an anonymous
 * visitor (website). Every access decision is made from this object, never
 * from anything the model says.
 */
final class Actor
{
    /**
     * @param  string[]  $staffPermissions  RightAlly designation keys, e.g. ['earningsView', 'payoutsView']
     */
    public function __construct(
        public readonly Role $role,
        public readonly ?int $id,
        public readonly string $displayName,
        public readonly ?string $adminLevel = null,
        public readonly array $staffPermissions = [],
        public readonly ?string $mobileToken = null,
        public readonly ?string $visitorKey = null,
    ) {}

    public static function visitor(string $visitorKey): self
    {
        return new self(Role::Visitor, null, 'Website visitor', visitorKey: $visitorKey);
    }

    /**
     * Stable key used for rate limits, conversations and the audit log.
     */
    public function key(): string
    {
        return $this->role === Role::Visitor
            ? 'visitor:'.$this->visitorKey
            : $this->role->value.':'.$this->id;
    }

    /**
     * RightAlly agent id as shown in the portal, e.g. RA000214.
     */
    public function agentCode(): ?string
    {
        return $this->role === Role::Agent && $this->id !== null
            ? 'RA'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT)
            : null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::Admin && $this->adminLevel === 'super';
    }

    public function hasStaffPermission(string $permission): bool
    {
        return in_array($permission, $this->staffPermissions, true);
    }
}
