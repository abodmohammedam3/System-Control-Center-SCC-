<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerContact>
 */
class CustomerContactFactory extends Factory
{
    protected $model = CustomerContact::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'type' => fake()->randomElement(['legal', 'commercial', 'other']),
            'name' => fake()->name(),
            'title' => fake()->optional()->jobTitle(),
            'email' => fake()->optional()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'notes' => null,
        ];
    }
}
