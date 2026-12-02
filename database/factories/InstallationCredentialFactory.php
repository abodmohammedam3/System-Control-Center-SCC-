<?php

namespace Database\Factories;

use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InstallationCredential>
 */
class InstallationCredentialFactory extends Factory
{
    protected $model = InstallationCredential::class;

    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory(),
            'key_id' => 'scc_'.Str::ulid()->toBase32(),
            'secret_encrypted' => bin2hex(random_bytes(32)),
            'status' => 'active',
        ];
    }

    public function rotating(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'rotating',
            'rotated_at' => now(),
            'expires_at' => now()->addHours(48),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_reason' => 'إلغاء اختباري',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subHour(),
        ]);
    }
}
