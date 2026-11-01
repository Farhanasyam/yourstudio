<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The Shopee shop this system is connected to (one row) and its API tokens. */
class ShopeeConnection extends Model
{
    protected $fillable = [
        'shop_id',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'shop_id' => 'integer',
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_token_expires_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public static function current(): ?self
    {
        return static::latest('id')->first();
    }
}
