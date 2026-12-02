<?php

namespace App\Modules\Features\Http\Controllers;

use App\Modules\Features\Actions\ClearInstallationFeatureOverrideAction;
use App\Modules\Features\Actions\SetInstallationFeatureOverrideAction;
use App\Modules\Features\Http\Requests\FeatureOverrideRequest;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Http\RedirectResponse;

/**
 * تجاوزات الميزات لكل تثبيت (FR-FEAT-002) — التعيين والمسح عبر Actions فقط.
 */
final class InstallationFeatureController
{
    public function override(FeatureOverrideRequest $request, Installation $installation, SetInstallationFeatureOverrideAction $action): RedirectResponse
    {
        $feature = ProductFeature::query()->findOrFail((string) $request->input('product_feature_id'));

        $action(
            $request->user(),
            $installation,
            $feature,
            $request->boolean('enabled'),
        );

        return back()->with('status', __('licensing.feature_override_set', ['key' => $feature->key]));
    }

    public function clear(FeatureOverrideRequest $request, Installation $installation, ClearInstallationFeatureOverrideAction $action): RedirectResponse
    {
        $feature = ProductFeature::query()->findOrFail((string) $request->input('product_feature_id'));

        $action($request->user(), $installation, $feature);

        return back()->with('status', __('licensing.feature_override_cleared', ['key' => $feature->key]));
    }
}
