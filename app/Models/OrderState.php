<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderState extends Model
{
    use HasFactory;

    const PENDING = 2;
    const DONE = 1;

    protected $table = "order_states";

    /**
     * Get id of order-state by type of order
     * @param int $state
     * @return int
     */
    public static function getOrderState(int $state): int
    {
        return match ($state) {
            self::DONE => self::query()->ready()->first()?->id,
            self::PENDING => self::query()->inProgress()->first()?->id,
            default => $state
        };

    }

    /**
     * Relationship between order and state is one to many
     * @return HasMany
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, "order_state_id");
    }

    public function getTypeAttribute()
    {
        if ($this->ready == 1)
            return "ready";
        return "in_progress";
    }

    /**
     * Query where state is ready
     * @param Builder $query
     * @return Builder
     */
    public function scopeReady(Builder $query): Builder
    {
        return $query->where("ready", true);
    }

    /**
     * Query where state in progressing
     * @param Builder $query
     * @return Builder
     */
    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where("in_progress", true);
    }

    public function scopeNotCompleted(Builder $query): Builder
    {
        return $query->where("in_progress", true)
            ->where("ready", false);
    }

    public static function getStateBeforePayment(): ?int
    {
        return self::query()->notCompleted()->first()?->id;
    }
}
