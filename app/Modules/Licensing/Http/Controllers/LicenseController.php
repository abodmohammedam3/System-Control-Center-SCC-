<?php

namespace App\Modules\Licensing\Http\Controllers;

use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Actions\IssueLicenseAction;
use App\Modules\Licensing\Http\Requests\StoreLicenseRequest;
use App\Modules\Licensing\Models\License;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

final class LicenseController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $licenses = License::query()
            ->with(['installation.customer', 'installation.product'])
            ->when($status !== '' && in_array($status, License::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('licensing.index', [
            'licenses' => $licenses,
            'filterStatus' => $status,
        ]);
    }

    public function create(Installation $installation): View
    {
        return view('licensing.create', [
            'installation' => $installation->load(['customer', 'product']),
        ]);
    }

    public function store(StoreLicenseRequest $request, Installation $installation, IssueLicenseAction $action): RedirectResponse
    {
        $license = $action(
            $request->user(),
            $installation,
            Carbon::parse((string) $request->input('starts_at')),
            Carbon::parse((string) $request->input('ends_at')),
            (int) ($request->input('grace_period_days') ?? 7),
            $request->limits(),
            $request->input('notes'),
        );

        return redirect()
            ->route('licenses.show', $license)
            ->with('status', __('licensing.issued'));
    }

    public function show(License $license): View
    {
        $license->load(['installation.customer', 'installation.product', 'events.actor']);

        return view('licensing.show', [
            'license' => $license,
            'events' => $license->events()->limit(50)->get(),
            'effectiveFeatures' => EffectiveFeatures::forInstallation($license->installation),
        ]);
    }
}
