<?php

namespace App\Modules\Monitoring\Http\Controllers;

use App\Modules\Installations\Models\Installation;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Models\Heartbeat;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * صفحة المراقبة — عرض حالة الاتصال وسجل التحوّلات وآخر النبضات
 * (خطة التنفيذ §4.10، بند قبول M6: «يظهر Online ثم Offline»).
 * الانقطاع لا يثبت وحده تعطل التطبيق — العرض يجمع الحالة ووقت آخر اتصال (§4.10).
 */
final class MonitoringController
{
    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', '');

        $installations = Installation::query()
            ->with(['customer:id,name', 'product:id,name'])
            ->withCount('credentials')
            ->when(in_array($statusFilter, Installation::CONNECTION_STATUSES, true), fn ($query) => $query->where('connection_status', $statusFilter))
            ->orderByDesc('last_heartbeat_at')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('monitoring.index', [
            'installations' => $installations,
            'statusFilter' => $statusFilter,
            'unreadCount' => Alert::query()->unread()->count(),
            'counts' => [
                'online' => Installation::query()->where('connection_status', 'online')->count(),
                'offline' => Installation::query()->where('connection_status', 'offline')->count(),
                'never_connected' => Installation::query()->where('connection_status', 'never_connected')->count(),
            ],
        ]);
    }

    public function show(Request $request, Installation $installation): View
    {
        $heartbeats = Heartbeat::query()
            ->where('installation_id', (string) $installation->getKey())
            ->orderByDesc('received_at')
            ->limit(50)
            ->get();

        $history = $installation->connectionHistory()->limit(50)->get();

        return view('monitoring.show', [
            'installation' => $installation->load(['customer:id,name', 'product:id,name']),
            'heartbeats' => $heartbeats,
            'history' => $history,
        ]);
    }
}
