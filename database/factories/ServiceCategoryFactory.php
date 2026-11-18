<?php

namespace Database\Factories;

use App\Modules\Orders\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya untuk pengujian. Tidak ada seed kategori awal (katalog boleh kosong, D6).
 *
 * @extends Factory<ServiceCategory>
 */
class ServiceCategoryFactory extends Factory
{
    protected $model = ServiceCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Kategori '.fake()->unique()->numerify('#####'),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
