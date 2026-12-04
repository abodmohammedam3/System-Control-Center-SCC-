<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Models\SupportAuthorization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportAuthorization>
 */
class SupportAuthorizationFactory extends Factory
{
    protected $model = SupportAuthorization::class;

    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory()->active()->create()->id,
            'scopes' => ['view_status', 'toggle_maintenance'],
            'valid_until' => now()->addDays(7),
            'created_by_customer_ref' => fake()->safeEmail(),
            'created_by' => User::factory()->withPassword('secret-password-1'),
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now(),
            'revoke_reason' => 'إلغاء بقرار العميل',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'valid_until' => now()->subHour(),
        ]);
    }

    public function withScopes(array $scopes): static
    {
        return $this->state(fn (array $attributes) => [
            'scopes' => $scopes,
        ]);
    }

    public function forInstallation(Installation $installation): static
    {
        return $this->state(fn (array $attributes) => [
            'installation_id' => $installation->id,
        ]);
    }
}
