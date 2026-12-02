<?php

namespace App\Modules\Features\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Features\Models\InstallationFeature;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تعيين تجاوز ميزة للتثبيت (FR-FEAT-002، خطة التنفيذ §4.3، مواصفات البناء §9.1):
 * - الميزة يجب أن تعود لمنتج التثبيت نفسه — رفض الميزة الأجنبية.
 * - صف واحد لكل (installation, feature): upsert بقيمة is_enabled صريحة.
 * - التجاوز ينعكس في لقطة الميزات عند التوقيع القادم فقط — بلا إعادة توقيع تلقائي.
 */
final class SetInstallationFeatureOverrideAction
{
    public function __invoke(?User $actor, Installation $installation, ProductFeature $feature, bool $enabled): InstallationFeature
    {
        if ((string) $feature->product_id !== (string) $installation->product_id) {
            throw ValidationException::withMessages([
                'feature' => __('licensing.feature_belongs_to_other_product'),
            ]);
        }

        return DB::transaction(function () use ($actor, $installation, $feature, $enabled): InstallationFeature {
            $previous = InstallationFeature::query()
                ->where('installation_id', (string) $installation->id)
                ->where('product_feature_id', (string) $feature->id)
                ->first();

            $override = InstallationFeature::query()->updateOrCreate(
                [
                    'installation_id' => $installation->id,
                    'product_feature_id' => $feature->id,
                ],
                [
                    'is_enabled' => $enabled,
                    'source' => 'override',
                    'updated_by' => $actor?->id,
                ],
            );

            AuditLogger::log('features.override_set', InstallationFeature::class, (string) $override->id, [
                'is_enabled' => $previous?->is_enabled,
            ], [
                'is_enabled' => $enabled,
            ], [
                'installation_uid' => $installation->uid,
                'feature_key' => $feature->key,
                'product_default' => (bool) $feature->default_enabled,
                'effective_features' => EffectiveFeatures::enabledKeys($installation),
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $override;
        });
    }
}
