<?php

namespace Database\Factories;

use App\Support\Branches\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya untuk pengujian. Cabang kedua dan seterusnya dibuat HANYA di database
 * test untuk membuktikan isolasi (ADR-001 §7.4 butir 3); cabang NS01 dibuat
 * oleh migration create_branches_table.
 *
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(2, 999);

        return [
            'code' => sprintf('UJI%03d', $number),
            'name' => "Cabang Uji {$number}",
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
