<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transmission extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = "transmissions";
    const BY_LOCATION = 'by_location';
    const CONSTANT = 'constant';
    const TEHRAN_PROVINCE = 8;
    const TEHRAN_CITY = 451;

    public static function getAllPricingTypes(): array
    {
        return array(Transmission::CONSTANT, Transmission::BY_LOCATION);
    }

    /**
     * Relationship between transmission and order is one to many
     * @return HasMany
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, "transport_id");
    }

    /**
     * Relationship between transmission and zone is one to one
     * @return HasOne
     */
    public function zone(): HasOne
    {
        return $this->hasOne(TransmissionZonePrice::class, "transmission_id");
    }

    /**
     * Relationship between transmission and province is one to one
     * @return HasOne
     */
    public function province(): HasOne
    {
        return $this->hasOne(TransmissionProvincePrice::class, "transmission_id");
    }
}
