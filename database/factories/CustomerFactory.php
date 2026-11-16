<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya untuk pengujian.
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Bentuk kanonik database (D9): +62 diikuti nomor nasional berawalan 8.
            'phone' => '+628'.fake()->numerify('#########'),
            'address' => fake()->optional()->address(),
        ];
    }
}
