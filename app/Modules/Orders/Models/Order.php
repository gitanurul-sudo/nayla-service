<?php

namespace App\Modules\Orders\Models;

use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\Priority;
use App\Modules\Orders\Enums\ServiceMode;
use App\Modules\Orders\Enums\ServiceStatus;
use App\Modules\Users\Models\User;
use App\Support\Branches\BelongsToBranch;
use App\Support\WhatsApp\WhatsAppNumber;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pesanan servis (spec 3.2 §3). Ber-cabang lewat BelongsToBranch (ADR-001 §7.4).
 *
 * - branch_id, order_number, service_status, priority, submission_token,
 *   received_by tidak diisi massal: diisi service (OrderIntakeService, 3.2.4).
 * - Data penerimaan terkunci setelah disimpan (G12); tidak ada edit biasa.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $order_number
 * @property ServiceStatus $service_status
 * @property Priority $priority
 * @property ServiceMode|null $service_mode
 */
class Order extends Model
{
    use BelongsToBranch;

    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** Nilai filter "Tanpa kategori" (query string ?kategori=tanpa). */
    public const CATEGORY_NONE = 'tanpa';

    /** Field penerimaan dari form tervalidasi; kolom sistem lewat forceFill. */
    protected $fillable = [
        'service_category_id',
        'initial_need',
        'device_brand',
        'device_model',
        'complaint',
        'accessories',
        'physical_condition',
        'service_mode',
        'alt_phone',
        'alt_contact_name',
    ];

    protected $attributes = [
        'priority' => 'normal',
        'service_status' => 'baru_dicatat',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_status' => ServiceStatus::class,
            'priority' => Priority::class,
            'service_mode' => ServiceMode::class,
            'cancellation_fee' => 'integer',
            'warranty_of_order_id' => 'integer',
        ];
    }

    /**
     * Cari nomor nota, model, nama, atau nomor HP pelanggan (daftar pesanan & dashboard).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $keyword): Builder
    {
        if ($keyword === '') {
            return $query;
        }

        $like = '%'.addcslashes($keyword, '%_\\').'%';
        $digits = WhatsAppNumber::searchDigits($keyword);

        return $query->where(function (Builder $q) use ($like, $digits) {
            $q->where('order_number', 'like', $like)
                ->orWhere('device_model', 'like', $like)
                ->orWhereHas('customer', function (Builder $customer) use ($like, $digits) {
                    $customer->where('name', 'like', $like);

                    if ($digits !== '') {
                        $customer->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
        });
    }

    /**
     * Filter kategori layanan: null = semua, CATEGORY_NONE = tanpa kategori, selain itu id kategori.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeInCategory(Builder $query, int|string|null $category): Builder
    {
        return match (true) {
            $category === null => $query,
            $category === self::CATEGORY_NONE => $query->whereNull('service_category_id'),
            default => $query->where('service_category_id', (int) $category),
        };
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /** @return HasMany<OrderAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(OrderAssignment::class);
    }

    /** @return HasOne<OrderAssignment, $this> */
    public function activeAssignment(): HasOne
    {
        return $this->hasOne(OrderAssignment::class)->whereNull('ended_at');
    }

    /** @return HasMany<OrderPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(OrderPhoto::class);
    }

    /** @return HasMany<OrderPriorityChange, $this> */
    public function priorityChanges(): HasMany
    {
        return $this->hasMany(OrderPriorityChange::class);
    }

    /** @return HasMany<OrderCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(OrderCorrection::class);
    }

    /** @return HasOne<OrderDeviceAccess, $this> */
    public function deviceAccess(): HasOne
    {
        return $this->hasOne(OrderDeviceAccess::class);
    }

    /** @return HasOne<DeviceHandover, $this> */
    public function handover(): HasOne
    {
        return $this->hasOne(DeviceHandover::class);
    }

    /**
     * Nota asal bila pesanan ini klaim garansi (Slice 7B).
     *
     * @return BelongsTo<self, $this>
     */
    public function warrantyOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'warranty_of_order_id');
    }

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }
}
