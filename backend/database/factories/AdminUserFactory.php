<?php

namespace Database\Factories;

use App\Enums\AdminRole;
use App\Enums\AdminStatus;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AdminUser> */
class AdminUserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'mot-de-passe-de-test',
            'role' => AdminRole::Admin,
            'status' => AdminStatus::Active,
        ];
    }

    public function role(AdminRole $role): static
    {
        return $this->state(['role' => $role]);
    }

    public function status(AdminStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    /** Compte dont la double authentification est déjà activée. */
    public function withTwoFactor(): static
    {
        return $this->state(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);
    }
}
