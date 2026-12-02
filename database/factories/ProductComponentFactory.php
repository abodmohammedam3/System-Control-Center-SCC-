<?php

namespace Database\Factories;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductComponent>
 */
class ProductComponentFactory extends Factory
{
    protected $model = ProductComponent::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => fake()->randomElement(['API', 'Web Portal', 'Android App', 'iOS App', 'Desktop Client', 'Mobile Flutter']),
            'type' => fake()->randomElement(ProductComponent::TYPES),
            'is_required' => true,
            'current_version' => fake()->optional(0.7)->numerify('1.#.#'),
            'status' => 'active',
        ];
    }
}
