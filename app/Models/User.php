<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Model
{

    protected $table = 'users';
    protected $connection = 'usercontainer';

    /**
     * Relationship between user and discount is many to many
     * @return BelongsToMany
     */
    public function discounts(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Discount::class,
            table: "discount_user",
            foreignPivotKey: "user_id",
            relatedPivotKey: "discount_id");
    }
}
