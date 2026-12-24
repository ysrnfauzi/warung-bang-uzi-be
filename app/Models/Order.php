<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const CHANNEL_QR = 'qr_meja';
    public const CHANNEL_KASIR = 'kasir';

    public const TYPE_DINE_IN = 'makan_ditempat';
    public const TYPE_TAKEAWAY = 'bungkus';

    public const STATUS_WAITING = 'menunggu_pembayaran';
    public const STATUS_PAID = 'dibayar';
    public const STATUS_PROCESSING = 'diproses';
    public const STATUS_READY = 'siap';
    public const STATUS_DONE = 'selesai';
    public const STATUS_CANCELLED = 'dibatalkan';
    public const STATUS_EXPIRED = 'kedaluwarsa';

    /** Status yang tampil di layar dapur. */
    public const KITCHEN_STATUSES = [self::STATUS_PAID, self::STATUS_PROCESSING, self::STATUS_READY];

    /** Transisi dapur yang sah: dari => ke. */
    public const KITCHEN_FLOW = [
        self::STATUS_PAID => self::STATUS_PROCESSING,
        self::STATUS_PROCESSING => self::STATUS_READY,
        self::STATUS_READY => self::STATUS_DONE,
    ];

    protected $fillable = [
        'order_code', 'dining_table_id', 'cashier_id', 'channel', 'order_type',
        'customer_name', 'customer_phone', 'status', 'subtotal', 'total', 'notes',
        'device_token', 'paid_at',
    ];

    protected $casts = [
        'dining_table_id' => 'integer',
        'cashier_id' => 'integer',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function diningTable()
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** Percobaan bayar terakhir (id terbesar). */
    public function latestPayment()
    {
        return $this->hasOne(Payment::class)->latestOfMany('id');
    }

    public function statusLogs()
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('id');
    }

    /**
     * Ubah status order dan catat di order_status_logs.
     * Panggil di dalam transaksi DB bila perlu atomik dengan perubahan lain.
     */
    public function transitionTo(string $to, ?int $changedBy = null): void
    {
        $from = $this->status;
        $this->status = $to;
        $this->save();

        $this->statusLogs()->create([
            'from_status' => $from,
            'to_status' => $to,
            'changed_by' => $changedBy,
        ]);
        $this->unsetRelation('statusLogs');
    }

    public function isPayable(): bool
    {
        return in_array($this->status, [self::STATUS_WAITING, self::STATUS_EXPIRED], true);
    }

    /** Relasi yang dibutuhkan OrderDetail. */
    public const DETAIL_RELATIONS = ['diningTable', 'items', 'latestPayment'];

    /** Relasi yang dibutuhkan StaffOrder. */
    public const STAFF_RELATIONS = ['diningTable', 'items', 'latestPayment', 'cashier', 'statusLogs'];

    /** OrderDetail: semua kolom orders + table, items, payment. device_token selalu null. */
    public function toDetailArray(): array
    {
        $this->loadMissing(self::DETAIL_RELATIONS);

        $data = $this->attributesToArray();
        $data['device_token'] = null;
        $data['table'] = $this->diningTable ? $this->diningTable->toPublicArray() : null;
        $data['items'] = $this->items->values()->toArray();
        $data['payment'] = $this->latestPayment ? $this->latestPayment->toArray() : null;

        return $data;
    }

    /** StaffOrder: OrderDetail + cashier_name + status_logs. */
    public function toStaffArray(): array
    {
        $this->loadMissing(self::STAFF_RELATIONS);

        $data = $this->toDetailArray();
        $data['cashier_name'] = $this->cashier ? $this->cashier->name : null;
        $data['status_logs'] = $this->statusLogs->values()->toArray();

        return $data;
    }
}
