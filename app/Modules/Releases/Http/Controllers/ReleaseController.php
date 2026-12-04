<?php

namespace App\Modules\Releases\Http\Controllers;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Products\Models\Product;
use App\Modules\Releases\Actions\CreateReleaseAction;
use App\Modules\Releases\Actions\PublishReleaseAction;
use App\Modules\Releases\Actions\UpdateReleaseAction;
use App\Modules\Releases\Actions\WithdrawReleaseAction;
use App\Modules\Releases\Http\Requests\StoreReleaseRequest;
use App\Modules\Releases\Http\Requests\UpdateReleaseRequest;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * إدارة الإصدارات — M9 (خطة التنفيذ §4.13/§8-M9؛ مواصفات البناء §9.2:
 * «Releases & Updates: تسجيل الإصدارات، تحديد الإلزامي مع موعد نهائي، لوحة
 * توزيع الإصدارات على التثبيتات، وتقارير نجاح/فشل التحديث»).
 * كل انتقالات الحالة عبر Actions حصراً — لا تعديل status مباشر (§0.1-6).
 */
final class ReleaseController
{
    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', '');
        $channelFilter = (string) $request->query('channel', '');
        $productFilter = (string) $request->query('product', '');

        $releases = Release::query()
            ->with(['product:id,name,code', 'component:id,name,type', 'creator:id,name'])
            ->withCount('approvals')
            ->when(in_array($statusFilter, Release::STATUSES, true), fn ($query) => $query->where('status', $statusFilter))
            ->when(in_array($channelFilter, Release::CHANNELS, true), fn ($query) => $query->where('channel', $channelFilter))
            ->when($productFilter !== '' && preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $productFilter) === 1, fn ($query) => $query->where('product_id', $productFilter))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('releases.index', [
            'releases' => $releases,
            'statusFilter' => $statusFilter,
            'channelFilter' => $channelFilter,
            'productFilter' => $productFilter,
            'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'counts' => [
                'draft' => Release::query()->where('status', Release::STATUS_DRAFT)->count(),
                'released' => Release::query()->where('status', Release::STATUS_RELEASED)->count(),
                'withdrawn' => Release::query()->where('status', Release::STATUS_WITHDRAWN)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('releases.create', [
            // المنتجات النشطة مع مكوناتها النشطة — الفحص النهائي في الـ Action
            'products' => Product::query()
                ->where('status', 'active')
                ->with(['components' => fn ($query) => $query->where('status', 'active')->orderBy('name')])
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'channels' => Release::CHANNELS,
        ]);
    }

    public function store(StoreReleaseRequest $request, CreateReleaseAction $action): RedirectResponse
    {
        $validated = $request->validated();

        $release = $action(
            $request->user(),
            (string) $validated['product_id'],
            (string) $validated['component_id'],
            (string) $validated['version'],
            (string) $validated['channel'],
            $validated['notes'] ?? null,
            (bool) $validated['is_mandatory'],
            $validated['mandatory_after'] ?? null,
            $validated['download_url'] ?? null,
            $validated['checksum_sha256'] ?? null,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('releases.show', $release)
            ->with('status', __('releases.release_created'));
    }

    public function show(Release $release): View
    {
        // لوحة توزيع هذا الإصدار: نشر مكونه عبر التثبيتات مع حالة الموافقة والتقارير
        $deployments = Deployment::query()
            ->where('component_id', $release->component_id)
            ->where('status', '!=', 'decommissioned')
            ->with([
                'installation:id,name,uid,customer_id,status',
                'installation.customer:id,name',
            ])
            ->orderBy('installation_id')
            ->paginate(20);

        $latestApprovals = UpdateApproval::query()
            ->where('release_id', $release->getKey())
            ->whereIn('installation_id', $deployments->getCollection()->pluck('installation_id'))
            ->orderByDesc('created_at')
            ->get()
            ->unique(fn (UpdateApproval $approval): string => (string) $approval->installation_id)
            ->keyBy(fn (UpdateApproval $approval): string => (string) $approval->installation_id);

        $reports = UpdateReport::query()
            ->where('to_release_id', $release->getKey())
            ->with(['installation:id,name,uid', 'approval:id,status'])
            ->orderByDesc('reported_at')
            ->limit(50)
            ->get();

        return view('releases.show', [
            'release' => $release->load(['product:id,name,code', 'component:id,name,type', 'creator:id,name']),
            'deployments' => $deployments,
            'latestApprovals' => $latestApprovals,
            'reports' => $reports,
            'approvalStatuses' => UpdateApproval::STATUSES,
        ]);
    }

    public function edit(Release $release): View
    {
        return view('releases.edit', [
            'release' => $release->load(['product:id,name,code', 'component:id,name,type']),
            'channels' => Release::CHANNELS,
        ]);
    }

    public function update(UpdateReleaseRequest $request, Release $release, UpdateReleaseAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $release,
            (array) $request->validated(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('releases.show', $release)
            ->with('status', __('releases.release_updated'));
    }

    public function publish(Request $request, Release $release, PublishReleaseAction $action): RedirectResponse
    {
        $action($request->user(), $release, $request->ip(), $request->userAgent());

        return redirect()
            ->route('releases.show', $release)
            ->with('status', __('releases.release_published'));
    }

    public function withdraw(Request $request, Release $release, WithdrawReleaseAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $release,
            (string) $request->input('reason', ''),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('releases.show', $release)
            ->with('status', __('releases.release_withdrawn'));
    }
}
