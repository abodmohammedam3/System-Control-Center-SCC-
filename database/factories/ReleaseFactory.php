<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Releases\Models\Release;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Release>
 */
class ReleaseFactory extends Factory
{
    protected $model = Release::class;

    private static int $sequence = 0;

    public function definition(): array
    {
        self::$sequence++;

        $component = ProductComponent::factory()->create();

        return [
            'product_id' => $component->product_id,
            'component_id' => $component->id,
            'version' => '1.'.self::$sequence.'.0',
            'channel' => 'stable',
            'notes' => 'إصلاح مشكلة اتصال وتحسين أداء الاستعلامات',
            'status' => Release::STATUS_DRAFT,
            'is_mandatory' => false,
            'mandatory_after' => null,
            'download_url' => null,
            'checksum_sha256' => null,
            'released_at' => null,
            'created_by' => User::factory()->withPassword('secret-password-1'),
        ];
    }

    public function released(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Release::STATUS_RELEASED,
            'released_at' => now(),
        ]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Release::STATUS_WITHDRAWN,
        ]);
    }

    public function mandatory(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_mandatory' => true,
        ]);
    }

    public function beta(): static
    {
        return $this->state(fn (array $attributes) => [
            'channel' => 'beta',
        ]);
    }

    public function withDistribution(): static
    {
        return $this->state(fn (array $attributes) => [
            'download_url' => 'https://releases.example.com/'.($attributes['version'] ?? '1.0.0').'.zip',
            'checksum_sha256' => str_repeat('ab', 32),
        ]);
    }

    public function forComponent(ProductComponent $component): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => $component->product_id,
            'component_id' => $component->id,
        ]);
    }

    public function forProduct(Product $product): static
    {
        return $this->state(fn (array $attributes) => [
            'product_id' => $product->id,
        ]);
    }
}
