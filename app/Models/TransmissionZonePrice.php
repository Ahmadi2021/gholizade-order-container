<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransmissionZonePrice extends Model
{
    use HasFactory;

    protected $table = "transmission_zone_prices";

    /**
     * Relationship between transmission and zone is one to one
     * @return BelongsTo
     */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class, "transmission_id");
    }

    /**
     * Query with zone
     * @param Builder $query
     * @param int|string $zone
     * @return Builder
     */
    public function scopeWhereZone(Builder $query, int|string $zone): Builder
    {
        return $query->where("zone", $zone);
    }
}
