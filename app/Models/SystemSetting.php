<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SystemSetting extends Model
{
    use HasFactory, Auditable;

    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
        'label',
        'description',
        'is_public'
    ];

    public function auditLabel(): string
    {
        return $this->label ?: $this->key;
    }

    protected static function booted()
    {
        // get() caches each setting; saving or deleting through the model clears it.
        // (A raw query builder update skips this, so change settings through the model.)
        $forget = fn (self $setting) => Cache::forget('setting.' . $setting->key);
        static::saved($forget);
        static::deleted($forget);
    }

    public static function get($key, $default = null)
    {
        // Cached as [type, value]; false marks "no such setting" so that isn't queried again either
        $row = Cache::rememberForever('setting.' . $key, function () use ($key) {
            $setting = static::where('key', $key)->first(['type', 'value']);
            return $setting ? [$setting->type, $setting->value] : false;
        });

        if ($row === false) {
            return $default;
        }

        [$type, $value] = $row;
        switch ($type) {
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'number':
                return is_numeric($value) ? (float) $value : $default;
            case 'json':
                return json_decode($value, true);
            default:
                return $value;
        }
    }

    public static function set($key, $value, $type = 'text')
    {
        if ($type === 'json') {
            $value = json_encode($value);
        } elseif ($type === 'boolean') {
            $value = $value ? '1' : '0';
        }

        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => $type]
        );
    }
}