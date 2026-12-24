<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'organization_id' => (string) config('sign.organization_id'), 'name' => 'Test '.fake()->unique()->numberBetween(1, 99999), 'email' => 'person'.fake()->unique()->numberBetween(1, 999999).'@schule.example',
            'role' => Role::Staff, 'password' => 'geheim-geheim-geheim', 'password_changed_at' => now(), 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(),
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(['role' => $role]);
    }
}
