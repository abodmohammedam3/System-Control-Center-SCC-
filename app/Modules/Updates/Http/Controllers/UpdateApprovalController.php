<?php

namespace App\Modules\Updates\Http\Controllers;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Actions\CancelUpdateApprovalAction;
use App\Modules\Updates\Actions\RequestUpdateApprovalAction;
use App\Modules\Updates\Http\Requests\StoreUpdateApprovalRequest;
use App\Modules\Updates\Http\Requests\UpdateCancelRequest;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use App\Modules\Updates\Services\AvailableUpdatesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * لوحة التحديثات والموافقات — M9 (خطة التنفيذ §4.13/§8-M9؛ مواصفات البناء §9.2:
 * «لوحة توزيع الإصدارات على التثبيتات، وتقارير نجاح/فشل التحديث»).
 * الطلبات عبر Actions حصراً — لا تعديل حالة مباشر (§0.1-6/7).
 */
final class UpdateApprovalController
{
    public function __construct(private readonly AvailableUpdatesService $availableUpdates) {}

    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('approval_status', '');
        $installationFilter = trim((string) $request->query('installation', ''));

        // لوحة التوزيع: كل تثبيت نشط مع التحديثات المتاحة لمكوناته وحالة موافقتها
        $installations = Installation::query()
            ->where('status', '!=', 'archived')
            ->with(['customer:id,name', 'product:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'uid', 'customer_id', 'product_id', 'status']);

        $distribution = collect();

        foreach ($installations as $installation) {
            $updates = $this->availableUpdates->forInstallation($installation);

            if ($updates !== []) {
                $distribution->push([
                    'installation' => $installation,
                    'updates' => $updates,
                ]);
            }
        }

        $approvals = UpdateApproval::query()
            ->with([
                'installation:id,name,uid',
                'release:id,version,channel,status',
                'release.component:id,name',
                'requester:id,name',
            ])
            ->when(in_array($statusFilter, UpdateApproval::STATUSES, true), fn ($query) => $query->where('status', $statusFilter))
            ->when($installationFilter !== '', function ($query) use ($installationFilter): void {
                $query->whereHas('installation', fn ($q) => $q->where('uid', $installationFilter));
            })
            ->orderByDesc('created_at')
            ->paginate(20, ['*'], 'approvals_page')
            ->withQueryString();

        $reports = UpdateReport::query()
            ->with([
                'installation:id,name,uid',
                'toRelease:id,version',
                'fromRelease:id,version',
                'component:id,name',
                'approval:id,status',
            ])
            ->orderByDesc('reported_at')
            ->paginate(20, ['*'], 'reports_page')
            ->withQueryString();

        return view('updates.index', [
            'distribution' => $distribution,
            'approvals' => $approvals,
            'reports' => $reports,
            'statusFilter' => $statusFilter,
            'installationFilter' => $installationFilter,
            'approvalStatuses' => UpdateApproval::STATUSES,
            'reportStatuses' => UpdateReport::STATUSES,
            'counts' => [
                'pending' => UpdateApproval::query()->where('status', UpdateApproval::STATUS_PENDING)->count(),
                'approved' => UpdateApproval::query()->where('status', UpdateApproval::STATUS_APPROVED)->count(),
                'executed_today' => UpdateReport::query()
                    ->where('status', UpdateReport::STATUS_SUCCEEDED)
                    ->where('reported_at', '>=', now()->startOfDay())
                    ->count(),
                'failed_total' => UpdateReport::query()->where('status', UpdateReport::STATUS_FAILED)->count(),
            ],
        ]);
    }

    /** تفاصيل التثبيت لطلب الموافقة — قائمة التثبيتات والإصدارات المتاحة. */
    public function create(): View
    {
        return view('updates.create', [
            'installations' => Installation::query()
                ->whereIn('status', ['active', 'maintenance'])
                ->with(['customer:id,name', 'product:id,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'uid', 'status', 'customer_id', 'product_id']),
            'releases' => Release::query()
                ->where('status', Release::STATUS_RELEASED)
                ->with('product:id,name,code')
                ->with('component:id,name,type,product_id')
                ->orderByDesc('released_at')
                ->get(['id', 'product_id', 'component_id', 'version', 'channel', 'is_mandatory', 'mandatory_after', 'notes']),
        ]);
    }

    public function store(StoreUpdateApprovalRequest $request, RequestUpdateApprovalAction $action): RedirectResponse
    {
        $validated = $request->validated();

        $approval = $action(
            $request->user(),
            Installation::query()->findOrFail((string) $validated['installation_id']),
            Release::query()->findOrFail((string) $validated['release_id']),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('updates.approvals.show', $approval)
            ->with('status', __('updates.approval_requested'));
    }

    public function show(UpdateApproval $approval): View
    {
        $reports = UpdateReport::query()
            ->where('installation_id', $approval->installation_id)
            ->where('to_release_id', $approval->release_id)
            ->with(['fromRelease:id,version', 'toRelease:id,version', 'component:id,name'])
            ->orderByDesc('reported_at')
            ->limit(100)
            ->get();

        return view('updates.show', [
            'approval' => $approval->load([
                'installation:id,name,uid,customer_id,product_id',
                'installation.customer:id,name',
                'installation.product:id,name',
                'release:id,product_id,component_id,version,channel,notes,is_mandatory,mandatory_after,status,download_url,checksum_sha256',
                'release.component:id,name',
                'requester:id,name',
                'canceller:id,name',
            ]),
            'reports' => $reports,
            'deployment' => Deployment::query()
                ->where('installation_id', $approval->installation_id)
                ->where('component_id', $approval->release->component_id)
                ->where('status', '!=', 'decommissioned')
                ->first(),
        ]);
    }

    public function cancel(UpdateCancelRequest $request, UpdateApproval $approval, CancelUpdateApprovalAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $approval,
            (string) $request->input('reason'),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('updates.approvals.show', $approval)
            ->with('status', __('updates.approval_cancelled'));
    }
}
