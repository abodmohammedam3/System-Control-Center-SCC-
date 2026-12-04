<?php

namespace App\Modules\Monitoring\Actions;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Licensing\Models\License;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * بناء مؤشرات لوحة التحكم — المرحلة M10 (خطة التنفيذ §8-M10: «بطاقات العملاء
 * والتثبيتات، Online/Offline، تراخيص واشتراكات قريبة الانتهاء، جلسات دعم،
 * آخر Audit، تنبيهات، تقارير وCache قصير»؛ مواصفات البناء §Dashboard:
 * «استعلامات مجمّعة مع Cache قصير (60 ثانية)»).
 * - بطاقة «تراخيص منتهية أو تنتهي خلال 30 يوماً (قابلة للضبط)» عبر إعداد
 *   dashboard_expiry_window_days (افتراضي 30).
 * - استعلامات COUNT مجمّعة (لا N+1)، والقوائم Limit ثابت مع Eager Loading
 *   لأسماء العميل/المنتج/الموظف.
 * - القبول: «الأرقام تطابق البيانات الفعلية» — كل رقم من استعلام فعلي واحد
 *   على الجداول المصدرية دون مشتقات مخزنة.
 */
final class BuildDashboardMetricsAction
{
    public const CACHE_KEY = 'dashboard.metrics';

    // Cache قصير 60 ثانية — مواصفات البناء §Dashboard حرفياً
    public const CACHE_SECONDS = 60;

    /**
     * @return array{
     *     users: array{total: int, active: int, two_factor: int},
     *     customers: array{total: int, active: int, archived: int},
     *     installations: array{total: int, by_status: array<string, int>, online: int, offline: int, never_connected: int},
     *     licenses: array{active: int, grace: int, expired: int, expiring_in_window: int},
     *     subscriptions: array{active: int, expired: int, expiring_in_window: int},
     *     support: array{active: int, awaiting_approval: int},
     *     alerts: array{unread: int, critical_unread: int},
     *     window_days: int,
     *     lists: array{
     *         expiring_licenses: Collection<int, License>,
     *         expiring_subscriptions: Collection<int, Subscription>,
     *         active_sessions: Collection<int, SupportSession>,
     *         recent_alerts: Collection<int, Alert>,
     *         recent_audit: Collection<int, AuditLog>,
     *     },
     * }
     */
    public function __invoke(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addSeconds(self::CACHE_SECONDS), function (): array {
            $windowDays = max(1, (int) SettingsRepository::get('dashboard_expiry_window_days', 30));
            $windowEnd = now()->addDays($windowDays);
            $now = now();

            return [
                'users' => $this->users(),
                'customers' => $this->customers(),
                'installations' => $this->installations(),
                'licenses' => $this->licenses($now, $windowEnd),
                'subscriptions' => $this->subscriptions($now, $windowEnd),
                'support' => $this->support(),
                'alerts' => $this->alerts(),
                'window_days' => $windowDays,
                'lists' => [
                    'expiring_licenses' => $this->expiringLicenses($now, $windowEnd),
                    'expiring_subscriptions' => $this->expiringSubscriptions($now, $windowEnd),
                    'active_sessions' => $this->activeSessions(),
                    'recent_alerts' => $this->recentAlerts(),
                    'recent_audit' => $this->recentAudit(),
                ],
            ];
        });
    }

    /** @return array{total: int, active: int, two_factor: int, roles: int} */
    private function users(): array
    {
        $row = DB::table('users')
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = \'active\' THEN 1 ELSE 0 END) as active, SUM(CASE WHEN two_factor_enabled_at IS NOT NULL THEN 1 ELSE 0 END) as two_factor')
            ->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'two_factor' => (int) $row->two_factor,
            'roles' => (int) DB::table('roles')->count(),
        ];
    }

    /** @return array{total: int, active: int, archived: int} */
    private function customers(): array
    {
        $row = DB::table('customers')
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = \'active\' THEN 1 ELSE 0 END) as active, SUM(CASE WHEN status = \'archived\' THEN 1 ELSE 0 END) as archived')
            ->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'archived' => (int) $row->archived,
        ];
    }

    /**
     * استعلامان مجمّعان — حسب حالة التثبيت وحسب حالة الاتصال (Online/Offline §Dashboard).
     *
     * @return array{total: int, by_status: array<string, int>, online: int, offline: int, never_connected: int}
     */
    private function installations(): array
    {
        $byStatus = DB::table('installations')
            ->select('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byConnection = DB::table('installations')
            ->select('connection_status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('connection_status')
            ->pluck('total', 'connection_status');

        return [
            'total' => (int) $byStatus->sum(),
            'by_status' => $byStatus->map(fn ($v): int => (int) $v)->all(),
            'online' => (int) ($byConnection['online'] ?? 0),
            'offline' => (int) ($byConnection['offline'] ?? 0),
            'never_connected' => (int) ($byConnection['never_connected'] ?? 0),
        ];
    }

    /**
     * بطاقة التراخيص: منتهية أو تنتهي خلال النافذة (§Dashboard) + عدّ الحالات.
     *
     * @return array{active: int, grace: int, expired: int, expiring_in_window: int}
     */
    private function licenses(Carbon $now, Carbon $windowEnd): array
    {
        $row = DB::table('licenses')
            ->selectRaw(implode(', ', [
                "SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active",
                "SUM(CASE WHEN status = 'grace' THEN 1 ELSE 0 END) as grace",
                "SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired",
                "SUM(CASE WHEN status IN ('active', 'grace') AND ends_at >= ? AND ends_at <= ? THEN 1 ELSE 0 END) as expiring",
            ]), [$now->toDateTimeString(), $windowEnd->toDateTimeString()])
            ->first();

        return [
            'active' => (int) $row->active,
            'grace' => (int) $row->grace,
            'expired' => (int) $row->expired,
            'expiring_in_window' => (int) $row->expiring,
        ];
    }

    /** @return array{active: int, expired: int, expiring_in_window: int} */
    private function subscriptions(Carbon $now, Carbon $windowEnd): array
    {
        $row = DB::table('subscriptions')
            ->selectRaw(implode(', ', [
                "SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active",
                "SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired",
                "SUM(CASE WHEN status = 'active' AND period_end >= ? AND period_end <= ? THEN 1 ELSE 0 END) as expiring",
            ]), [$now->toDateTimeString(), $windowEnd->toDateTimeString()])
            ->first();

        return [
            'active' => (int) $row->active,
            'expired' => (int) $row->expired,
            'expiring_in_window' => (int) $row->expiring,
        ];
    }

    /** @return array{active: int, awaiting_approval: int} */
    private function support(): array
    {
        $row = DB::table('support_sessions')
            ->selectRaw(implode(', ', [
                "SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active",
                "SUM(CASE WHEN status = 'awaiting_approval' THEN 1 ELSE 0 END) as awaiting",
            ]))
            ->first();

        return [
            'active' => (int) $row->active,
            'awaiting_approval' => (int) $row->awaiting,
        ];
    }

    /** @return array{unread: int, critical_unread: int} */
    private function alerts(): array
    {
        $row = DB::table('alerts')
            ->selectRaw(implode(', ', [
                'SUM(CASE WHEN acknowledged_at IS NULL THEN 1 ELSE 0 END) as unread',
                "SUM(CASE WHEN acknowledged_at IS NULL AND severity = 'critical' THEN 1 ELSE 0 END) as critical",
            ]))
            ->first();

        return [
            'unread' => (int) $row->unread,
            'critical_unread' => (int) $row->critical,
        ];
    }

    /** تراخيص قاربت الانتهاء — الأقرب أولاً (Limit 10). */
    private function expiringLicenses(Carbon $now, Carbon $windowEnd): Collection
    {
        return License::query()
            ->with(['installation:id,name,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name'])
            ->whereIn('status', ['active', 'grace'])
            ->where('ends_at', '>=', $now)
            ->where('ends_at', '<=', $windowEnd)
            ->orderBy('ends_at')
            ->limit(10)
            ->get();
    }

    /** اشتراكات قاربت الانتهاء — الأقرب أولاً (Limit 10). */
    private function expiringSubscriptions(Carbon $now, Carbon $windowEnd): Collection
    {
        return Subscription::query()
            ->with(['installation:id,name,customer_id', 'installation.customer:id,name'])
            ->where('status', 'active')
            ->where('period_end', '>=', $now)
            ->where('period_end', '<=', $windowEnd)
            ->orderBy('period_end')
            ->limit(10)
            ->get();
    }

    /** جلسات الدعم النشطة — الأقرب للانتهاء أولاً (Limit 10، §Dashboard: جلسات دعم نشطة). */
    private function activeSessions(): Collection
    {
        return SupportSession::query()
            ->with(['installation:id,name,customer_id', 'installation.customer:id,name', 'agent:id,name'])
            ->where('status', SupportSession::STATUS_ACTIVE)
            ->orderBy('expires_at')
            ->limit(10)
            ->get();
    }

    /** أحدث 10 تنبيهات (الأحدث أولاً). */
    private function recentAlerts(): Collection
    {
        return Alert::query()
            ->with(['installation:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();
    }

    /** آخر 20 حدثاً من Audit — مواصفات البناء §Dashboard حرفياً. */
    private function recentAudit(): Collection
    {
        return AuditLog::query()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();
    }
}
