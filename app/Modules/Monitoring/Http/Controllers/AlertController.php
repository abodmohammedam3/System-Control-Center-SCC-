<?php

namespace App\Modules\Monitoring\Http\Controllers;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Monitoring\Models\Alert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * مركز التنبيهات — المرحلة M10 (خطة التنفيذ §8-M10: «تنبيهات»، مواصفات
 * البناء §Monitoring: «تنبيهات داخلية وبريدية عند الانقطاع والعودة»).
 * - العرض بالفلاتر (النوع/الشدة/الحالة) مع Pagination (§11: Pagination في كل القوائم).
 * - الإقرار (acknowledge) بصلاحية خاصة monitoring.acknowledge — تحديث شرطي
 *   whereNull(acknowledged_at) بمعاملة واحدة مع Audit (§0.1-11): سباق إقرارين
 *   يسمح بأول إقرار حصراً، ولا يُحذف التنبيه أبداً — الأثر يبقى.
 */
final class AlertController
{
    public function index(Request $request): View
    {
        $type = (string) $request->query('type', '');
        $severity = (string) $request->query('severity', '');
        $state = (string) $request->query('state', '');

        $alerts = Alert::query()
            ->with(['installation:id,name'])
            ->when(in_array($type, Alert::TYPES, true), fn ($query) => $query->where('type', $type))
            ->when(in_array($severity, Alert::SEVERITIES, true), fn ($query) => $query->where('severity', $severity))
            ->when($state === 'unread', fn ($query) => $query->whereNull('acknowledged_at'))
            ->when($state === 'acknowledged', fn ($query) => $query->whereNotNull('acknowledged_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('alerts.index', [
            'alerts' => $alerts,
            'type' => $type,
            'severity' => $severity,
            'state' => $state,
            'unreadCount' => Alert::query()->unread()->count(),
        ]);
    }

    public function acknowledge(Request $request, Alert $alert): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // إقرار ذري: WHERE acknowledged_at IS NULL — أول إقرار حصراً (بلا استبدال الآثار)
        $acknowledged = DB::transaction(function () use ($alert, $user): bool {
            $updated = Alert::query()
                ->whereKey($alert->getKey())
                ->whereNull('acknowledged_at')
                ->update([
                    'acknowledged_at' => now(),
                    'acknowledged_by' => $user->id,
                ]);

            return $updated === 1;
        });

        if ($acknowledged) {
            AuditLogger::log('alerts.acknowledged', Alert::class, (string) $alert->getKey(), [
                'acknowledged_at' => null,
            ], [
                'acknowledged_at' => now()->utc()->toIso8601String(),
            ], [
                'type' => $alert->type,
                'severity' => $alert->severity,
            ], $request->ip(), $request->userAgent(), null, $user);
        }

        return redirect()
            ->route('alerts.index', $request->query())
            ->with('status', $acknowledged ? __('monitoring.alerts_ack_done') : __('monitoring.alerts_ack_already'));
    }
}
