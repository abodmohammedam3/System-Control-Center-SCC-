<?php

namespace App\Modules\Features\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Features\Models\InstallationFeature;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Support\Facades\DB;

/**
 * مسح تجاوز الميزة — يعود التثبيت إلى الافتراضي من المنتج (FR-FEAT-002).
 * مسح تجاوز غير موجود عملية لا أثر لها (no-op) تُسجل للتدقيق فقط.
 */
final class ClearInstallationFeatureOverrideAction
{
    public function __invoke(?User $actor, Installation $installation, ProductFeature $feature): void
    {
        DB::transaction(function () use ($actor, $installation, $feature): void {
            $deleted = InstallationFeature::query()
                ->where('installation_id', (string) $installation->id)
                ->where('product_feature_id', (string) $feature->id)
                ->first();

            if ($deleted !== null) {
                $deleted->delete();
            }

            AuditLogger::log('features.override_cleared', InstallationFeature::class, (string) $deleted?->id, [
                'is_enabled' => $deleted?->is_enabled,
            ], null, [
                'installation_uid' => $installation->uid,
                'feature_key' => $feature->key,
                'product_default' => (bool) $feature->default_enabled,
                'effective_features' => EffectiveFeatures::enabledKeys($installation),
                'had_override' => $deleted !== null,
            ], request()?->ip(), request()?->userAgent(), null, $actor);
        });
    }
}
