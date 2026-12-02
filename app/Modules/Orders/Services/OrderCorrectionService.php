<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\Order;
use App\Modules\Users\Models\User;
use BackedEnum;
use Illuminate\Support\Facades\DB;

/**
 * Koreksi data penerimaan (G12, G12a; AC-47). Satu baris order_corrections per
 * field yang benar-benar berubah, dalam transaksi yang sama dengan perubahan.
 * Field di luar G12a tidak pernah disentuh.
 */
class OrderCorrectionService
{
    /** Field yang boleh dikoreksi (G12a FINAL). */
    public const FIELDS = [
        'device_brand',
        'device_model',
        'initial_need',
        'complaint',
        'accessories',
        'physical_condition',
        'service_category_id',
        'service_mode',
        'alt_phone',
        'alt_contact_name',
    ];

    /**
     * @param  array<string, mixed>  $values  hanya kunci dari FIELDS
     * @return int jumlah field yang berubah
     */
    public function correct(Order $order, array $values, string $reason, User $admin): int
    {
        return DB::transaction(function () use ($order, $values, $reason, $admin) {
            $order = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $changes = [];

            foreach (array_intersect_key($values, array_flip(self::FIELDS)) as $field => $new) {
                $old = self::scalar($order->getAttribute($field));
                $new = self::scalar($new);

                if ($old !== $new) {
                    $changes[$field] = [$old, $new];
                }
            }

            if ($changes === []) {
                return 0;
            }

            $order->forceFill(array_map(fn ($pair) => $pair[1], $changes))->save();

            foreach ($changes as $field => [$old, $new]) {
                $order->corrections()->create([
                    'field' => $field,
                    'old_value' => $old,
                    'new_value' => $new,
                    'reason' => $reason,
                    'corrected_by' => $admin->getKey(),
                ]);
            }

            return count($changes);
        });
    }

    private static function scalar(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        return $value === null || $value === '' ? null : (string) $value;
    }
}
