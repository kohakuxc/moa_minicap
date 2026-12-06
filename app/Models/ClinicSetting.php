<?php

namespace App\Models;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ClinicSetting extends Model
{
    public const KEY_CONSULTATION_FEE = 'consultation_fee';

    public const DEFAULT_CONSULTATION_FEE = 1500.00;

    public const CACHE_CONSULTATION_FEE_KEY = 'clinic_settings.consultation_fee';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function consultationFee(): float
    {
        if (static::getConnectionResolver() === null) {
            return self::DEFAULT_CONSULTATION_FEE;
        }

        try {
            if (! Schema::hasTable('clinic_settings')) {
                return self::DEFAULT_CONSULTATION_FEE;
            }
        } catch (\Throwable) {
            return self::DEFAULT_CONSULTATION_FEE;
        }

        $fetch = static function (): float {
            $raw = static::where('key', self::KEY_CONSULTATION_FEE)->value('value');

            return is_numeric($raw) ? round((float) $raw, 2) : self::DEFAULT_CONSULTATION_FEE;
        };

        $app = Container::getInstance();
        if ($app !== null && $app->bound('cache')) {
            return (float) Cache::remember(self::CACHE_CONSULTATION_FEE_KEY, 60, $fetch);
        }

        return $fetch();
    }

    public static function setValue(string $key, ?string $value): self
    {
        $setting = static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );

        $app = Container::getInstance();
        if ($app !== null && $app->bound('cache') && $key === self::KEY_CONSULTATION_FEE) {
            Cache::forget(self::CACHE_CONSULTATION_FEE_KEY);
        }

        return $setting;
    }
}
