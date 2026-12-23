<?php

namespace App\Models;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A back office user. Normal users are created on first single sign-on from
 * RightAlly (rightally_ref = "admin:3" or "staff:5") and have no password
 * here. The one emergency account has a password and two-factor login.
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication
{
    use HasFactory, Notifiable;

    /** Staff need one of these RightAlly permissions to open the back office. */
    public const STAFF_BACKOFFICE_PERMISSIONS = ['aiAssistant', 'dashboard'];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'rightally_ref', 'admin_level',
        'staff_permissions', 'is_emergency', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'staff_permissions' => 'array',
            'is_emergency' => 'boolean',
            'two_factor_secret' => 'encrypted',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->is_emergency) {
            return true;
        }
        if ($this->role === 'admin') {
            return true;
        }
        if ($this->role === 'staff') {
            return (bool) array_intersect(self::STAFF_BACKOFFICE_PERMISSIONS, $this->staff_permissions ?? []);
        }

        return false;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->two_factor_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->two_factor_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_emergency || ($this->role === 'admin' && $this->admin_level === 'super');
    }

    /**
     * Admins manage everything; staff may read conversations and edit knowledge
     * but only admins change access rules, spending limits and public settings.
     */
    public function canManageSettings(): bool
    {
        return $this->is_emergency || $this->role === 'admin';
    }
}
