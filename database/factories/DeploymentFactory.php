<?php

namespace Database\Factories;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deployment>
 */
class DeploymentFactory extends Factory
{
    protected $model = Deployment::class;

    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory(),
            'component_id' => ProductComponent::factory(),
            'hosting_type' => fake()->randomElement(Deployment::HOSTING_TYPES),
            'isolation' => fake()->randomElement(Deployment::ISOLATIONS),
            'base_url' => fake()->optional(0.8)->url(),
            'version' => fake()->optional(0.8)->numerify('1.#.#'),
            'status' => 'planned',
            'notes' => null,
        ];
    }

    public function deployed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'deployed',
        ]);
    }

    public function degraded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'degraded',
        ]);
    }

    public function offline(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'offline',
        ]);
    }

    public function decommissioned(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'decommissioned',
        ]);
    }

    public function customerHosted(): static
    {
        return $this->state(fn (array $attributes) => [
            'hosting_type' => 'customer_hosted',
        ]);
    }

    public function providerHosted(): static
    {
        return $this->state(fn (array $attributes) => [
            'hosting_type' => 'provider_hosted',
        ]);
    }
}
