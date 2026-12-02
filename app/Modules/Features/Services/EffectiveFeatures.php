<?php

namespace App\Modules\Features\Services;

use App\Modules\Features\Models\InstallationFeature;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductFeature;

/**
 * حسم الميزات الفعالة للتثبيت (FR-FEAT-002، خطة التنفيذ §4.3):
 * دمج افتراضيات المنتج مع تجاوزات التثبيت — غياب تجاوز يعني الافتراضي.
 * المخرجات تدخل لقطة الميزات في الترخيص الموقّع (features[] مفاتيح الممكنة فقط).
 */
final class EffectiveFeatures
{
    /**
     * الميزات الفعالة كاملة (للواجهة الإدارية) — مرتبة بمفتاح الميزة.
     *
     * @return list<array{id: string, key: string, name: string, enabled: bool, source: string, overridden: bool}>
     */
    public static function forInstallation(Installation $installation): array
    {
        $overrides = InstallationFeature::query()
            ->where('installation_id', (string) $installation->id)
            ->pluck('is_enabled', 'product_feature_id');

        $result = [];

        $features = ProductFeature::query()
            ->where('product_id', (string) $installation->product_id)
            ->orderBy('key')
            ->get();

        foreach ($features as $feature) {
            $overridden = $overrides->has((string) $feature->id);
            $enabled = $overridden
                ? (bool) $overrides->get((string) $feature->id)
                : (bool) $feature->default_enabled;

            $result[] = [
                'id' => (string) $feature->id,
                'key' => $feature->key,
                'name' => $feature->name,
                'enabled' => $enabled,
                'source' => $overridden ? 'override' : 'default',
                'overridden' => $overridden,
            ];
        }

        return $result;
    }

    /**
     * لقطة مفاتيح الميزات الممكنة فقط — هي ما يدخل رمز الترخيص الموقّع (§7.5).
     *
     * @return list<string>
     */
    public static function enabledKeys(Installation $installation): array
    {
        $keys = [];

        foreach (self::forInstallation($installation) as $feature) {
            if ($feature['enabled']) {
                $keys[] = $feature['key'];
            }
        }

        sort($keys, SORT_STRING);

        return $keys;
    }
}
