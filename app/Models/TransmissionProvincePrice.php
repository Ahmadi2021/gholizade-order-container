<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransmissionProvincePrice extends Model
{
    use HasFactory;

    protected $table = "transmission_provience_prices";

    /**
     * Relationship between transmission and province is one to one
     * @return BelongsTo
     */
    public function transmission(): BelongsTo
    {
        return $this->belongsTo(Transmission::class, "transmission_id");
    }

    /**
     * Query with province-id
     * @param Builder $query
     * @param string|int $provinceId
     * @return Builder
     */
    public function scopeWhereProvince(Builder $query, string|int $provinceId): Builder
    {
        return $query->where("provience_id", $provinceId);
    }

    /**
     * Query with city-id
     * @param Builder $query
     * @param string|int $cityId
     * @return Builder
     */
    public function scopeWhereCity(Builder $query, string|int $cityId): Builder
    {
        return $query->where("city_id", $cityId);
    }
}
