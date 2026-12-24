<?php

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Lokales Konto (AN1). Eine Rolle je Konto; geprüft wird immer das Recht (Gate), nie der Rollenname.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $email
 * @property string|null $mobile_number
 * @property Role $role
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property CarbonImmutable|null $password_changed_at
 * @property CarbonImmutable|null $disabled_at
 * @property CarbonImmutable|null $deletion_announced_at
 * @property bool $is_emergency
 * @property int $lock_version
 * @property CarbonImmutable $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use FollowsSignRules, HasFactory, Notifiable;

    protected $attributes = ['lock_version' => 1, 'role' => 'staff', 'is_emergency' => false];

    protected $fillable = ['organization_id', 'name', 'email', 'mobile_number', 'role', 'password'];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
            'deletion_announced_at' => 'immutable_datetime',
            'is_emergency' => 'boolean',
        ];
    }

    /** «Angemeldet bleiben» gibt es nicht: keine Spalte für ein dauerhaftes Token. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function isActive(): bool
    {
        return $this->disabled_at === null;
    }

    public function hasTotp(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        return $this->isActive() ? [$this->role->value] : [];
    }
}
