<?php

namespace App\Modules\Devices\Http\Controllers;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Devices\Actions\AdminUnregisterDeviceAction;
use App\Modules\Devices\Actions\BlockDeviceAction;
use App\Modules\Devices\Actions\UnblockDeviceAction;
use App\Modules\Devices\Http\Requests\DeviceReasonRequest;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * إدارة الأجهزة — مرحلة M7 (خطة التنفيذ §4.11/§8-M7، مواصفات البناء §9.2):
 * قائمة مع فلترة بالنوع والحالة والإصدار وآخر اتصال، صفحة تفصيل بسجل
 * العمليات (Audit)، إلغاء تسجيل، حظر/فك حظر بسبب إلزامي — كل الانتقالات
 * عبر Actions حصراً بفحص خادمي للصلاحية (لا اعتماد على الواجهة §0.1-7).
 */
final class DeviceController
{
    /** خيارات فلتر «آخر اتصال» — اتصال خلال N يوم، أو بلا اتصال حديث (أكثر من 30 يوماً). */
    private const LAST_SEEN_FILTERS = ['1', '7', '30', 'stale'];

    public function index(Request $request): View
    {
        $typeFilter = (string) $request->query('type', '');
        $statusFilter = (string) $request->query('status', '');
        $appVersionFilter = trim((string) $request->query('app_version', ''));
        $lastSeenFilter = (string) $request->query('last_seen', '');
        $installationFilter = (string) $request->query('installation', '');

        if (! in_array($lastSeenFilter, self::LAST_SEEN_FILTERS, true)) {
            $lastSeenFilter = '';
        }

        $devices = Device::query()
            ->with(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name'])
            ->when(in_array($typeFilter, Device::TYPES, true), fn ($query) => $query->where('type', $typeFilter))
            ->when(in_array($statusFilter, Device::STATUSES, true), fn ($query) => $query->where('status', $statusFilter))
            ->when($appVersionFilter !== '', fn ($query) => $query->where('app_version', 'like', '%'.$appVersionFilter.'%'))
            ->when($installationFilter !== '', function ($query) use ($installationFilter): void {
                $query->whereHas('installation', fn ($q) => $q->where('uid', $installationFilter));
            })
            ->when($lastSeenFilter !== '', function ($query) use ($lastSeenFilter): void {
                if ($lastSeenFilter === 'stale') {
                    $query->where('last_seen_at', '<', now()->subDays(30));

                    return;
                }

                $query->where('last_seen_at', '>=', now()->subDays((int) $lastSeenFilter));
            })
            ->orderByDesc('last_seen_at')
            ->orderBy('device_uid')
            ->paginate(20)
            ->withQueryString();

        return view('devices.index', [
            'devices' => $devices,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'appVersionFilter' => $appVersionFilter,
            'lastSeenFilter' => $lastSeenFilter,
            'installationFilter' => $installationFilter,
            'counts' => [
                'active' => Device::query()->where('status', 'active')->count(),
                'unregistered' => Device::query()->where('status', 'unregistered')->count(),
                'blocked' => Device::query()->where('status', 'blocked')->count(),
            ],
        ]);
    }

    public function show(Request $request, Device $device): View
    {
        // سجل عمليات الجهاز — الأحداث المسجلة في Audit (append-only §4.14)
        $operations = AuditLog::query()
            ->where('entity_type', Device::class)
            ->where('entity_id', (string) $device->getKey())
            ->orderByDesc('occurred_at')
            ->limit(50)
            ->get();

        return view('devices.show', [
            'device' => $device->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name']),
            'operations' => $operations,
            'activeDevicesCount' => Device::query()
                ->where('installation_id', (string) $device->installation_id)
                ->where('status', 'active')
                ->count(),
        ]);
    }

    public function unregister(Request $request, Device $device, AdminUnregisterDeviceAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $action(
            $request->user(),
            $device,
            $validated['note'] ?? null,
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', __('devices.unregistered'));
    }

    public function block(DeviceReasonRequest $request, Device $device, BlockDeviceAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $device,
            (string) $request->input('reason'),
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', __('devices.blocked'));
    }

    public function unblock(DeviceReasonRequest $request, Device $device, UnblockDeviceAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $device,
            (string) $request->input('reason'),
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', __('devices.unblocked'));
    }
}
