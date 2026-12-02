<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderInstallments extends Model
{
    use HasFactory;

    const PAYED = 'پرداخت شده', PENDING = 'درانتظار پرداخت';
    protected $fillable = [
        'status',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function persianStatus(): string
    {
        return ($this->status)
            ? self::PAYED
            : self::PENDING;
    }

    public function getInstallmentNumber()
    {
        return OrderInstallments::query()->where('order_id', $this->order_id)->pluck('id')->search($this->id) + 1;
    }
}
