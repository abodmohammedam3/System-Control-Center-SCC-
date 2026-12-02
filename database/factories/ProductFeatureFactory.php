<?php

namespace Database\Factories;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductFeature>
 */
class ProductFeatureFactory extends Factory
{
    protected $model = ProductFeature::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'key' => fake()->unique()->slug(2, false),
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'default_enabled' => false,
        ];
    }
}
