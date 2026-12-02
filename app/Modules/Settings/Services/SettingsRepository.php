<?php

namespace App\Modules\Settings\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Settings\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * مستودع الإعدادات: قراءة مع Cache قصير (60 ثانية) وكتابة تدقيقية.
 * المفاتيح المسموحة وقيودها معرّفة في config/scc.php (definitions).
 */
final class SettingsRepository
{
    public const CACHE_KEY = 'settings.all';

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addSeconds(60), function (): array {
            $values = [];

            foreach (Setting::query()->get() as $setting) {
                $values[$setting->key] = $setting->value;
            }

            return $values;
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value, ?User $by = null): Setting
    {
        $setting = Setting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'scope' => 'global',
                'updated_by' => $by?->getAuthIdentifier(),
            ],
        );

        self::flush();

        return $setting;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * تحديث دفعي مع تدقيق واحد يجمع القديم والجديد.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $previous
     */
    public static function setMany(array $values, array $previous, ?User $by = null): void
    {
        foreach ($values as $key => $value) {
            self::set($key, $value, $by);
        }

        AuditLogger::log('settings.updated', Setting::class, null, $previous, $values);
    }
}
