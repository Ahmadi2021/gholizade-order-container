<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Bank extends Model
{
    use HasFactory;

    const CASH_NAME = "CASH";
    const MONEY_BAG_NAME = "MONEY BAG";
    const IRANKISH_NAME = "IRANKISH";
    const SADERAT_NAME = "SADERAT";
    const ZARINPAL_NAME = "ZARINPAL";
    const PARSIAN_NAME = "PARSIAN";
    const PASARGAD_NAME = "PASARGAD";
    const SAMAN_NAME = "SAMAN";
    const SAMAN_MOBILE_NAME = "SAMAN MOBILE";
    const ASAN_PARDAKHAT_NAME = "ASAN PARDAKHT";
    const PAY_IR_NAME = "PAY.IR";
    const MELLI_NAME = "MELLI";
    const MELLAT_NAME = "MELLAT";
    const JAHAN_PAY_NAME = "JAHAN PAY";
    const PAY_LINE_NAME = "PAYLINE";
    const PAYPAL_NAME = "PAYPAL";
    const INACTIVE_STATUS = "inactive";

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public static function getAllBankNames(): array
    {
        return [
            self::CASH_NAME, self::MONEY_BAG_NAME, self::IRANKISH_NAME,
            self::SADERAT_NAME, self::ZARINPAL_NAME, self::PARSIAN_NAME,
            self::PASARGAD_NAME, self::SAMAN_NAME, self::SAMAN_MOBILE_NAME,
            self::ASAN_PARDAKHAT_NAME, self::PAY_IR_NAME, self::MELLI_NAME,
            self::MELLAT_NAME, self::JAHAN_PAY_NAME, self::PAY_LINE_NAME,
            self::PAYPAL_NAME,
        ];
    }

    public static function getFirstBank(): Model|Builder|null
    {
        return self::query()->active()->whereNotIn("name", [self::MONEY_BAG_NAME])->first();
    }

    public static function findBankByName(string $name): Model|Builder|null
    {
        return self::query()->where("name", $name)->first();
    }
}
