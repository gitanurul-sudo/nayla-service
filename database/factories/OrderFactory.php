<?php

namespace Database\Factories;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pesanan uji. branch_id TIDAK diisi: trait BelongsToBranch mengisinya dari
 * konteks tepercaya (login staf / SystemBranchContext), jadi buat pesanan
 * setelah actingAs staf cabang yang dituju.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_number' => 'UJI-'.fake()->unique()->numerify('####-#####'),
            'customer_id' => Customer::factory(),
            'initial_need' => 'Ganti layar',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A52',
            'complaint' => 'Layar retak, sentuhan tidak responsif',
            'accessories' => 'Tanpa charger',
            'physical_condition' => 'Lecet di sudut kanan atas',
            'submission_token' => (string) Str::uuid(),
            'received_by' => User::factory()->admin(),
        ];
    }
}
