<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Installation>
 */
class InstallationFactory extends Factory
{
    protected $model = Installation::class;

    public function definition(): array
    {
        return [
            'uid' => (string) Str::ulid(),
            'customer_id' => Customer::factory(),
            'product_id' => Product::factory(),
            'name' => 'تثبيت '.fake()->unique()->company(),
            'status' => 'pending_activation',
            'db_strategy' => fake()->randomElement(Installation::DB_STRATEGIES),
            'tenant_id' => null,
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
            'notes' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
            'activated_at' => now(),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspend_reason' => 'تعليق مؤقت للاختبار',
        ]);
    }

    public function maintenance(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'maintenance',
            'maintenance_started_at' => now(),
            'maintenance_reason' => 'صيانة دورية',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'expired',
            'activated_at' => now()->subDays(30),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'archived',
        ]);
    }

    public function forTenantDatabase(): static
    {
        return $this->state(fn (array $attributes) => [
            'db_strategy' => 'database_per_tenant',
            'tenant_id' => 'tenant_'.fake()->lexify('??????'),
        ]);
    }
}
