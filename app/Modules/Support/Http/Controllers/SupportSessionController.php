<?php

namespace App\Modules\Support\Http\Controllers;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Actions\CancelSupportSessionAction;
use App\Modules\Support\Actions\EndSupportSessionAction;
use App\Modules\Support\Actions\RequestSupportSessionAction;
use App\Modules\Support\Actions\StartSupportSessionAction;
use App\Modules\Support\Actions\TerminateSupportSessionAction;
use App\Modules\Support\Http\Requests\StoreSupportSessionRequest;
use App\Modules\Support\Http\Requests\SupportReasonRequest;
use App\Modules\Support\Models\SupportAuthorization;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * وحدة الدعم الفني — جلسات الدعم (M8: خطة التنفيذ §8-M8؛ مواصفات البناء §9.2
 * «Remote Support: طلب الجلسة، اختيار الموظف والـ Scopes والمدة، المراقبة الحية،
 * الإنهاء اليدوي، وسجل كامل للأحداث»). كل الانتقالات عبر Actions حصراً —
 * لا تعديل حالة مباشر (§0.1-6/7).
 */
final class SupportSessionController
{
    public function index(Request $request): View
    {
        $statusFilter = (string) $request->query('status', '');
        $installationFilter = trim((string) $request->query('installation', ''));

        $sessions = SupportSession::query()
            ->with(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'agent:id,name'])
            ->when(in_array($statusFilter, SupportSession::STATUSES, true), fn ($query) => $query->where('status', $statusFilter))
            ->when($installationFilter !== '', function ($query) use ($installationFilter): void {
                $query->whereHas('installation', fn ($q) => $q->where('uid', $installationFilter));
            })
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('support.sessions.index', [
            'sessions' => $sessions,
            'statusFilter' => $statusFilter,
            'installationFilter' => $installationFilter,
            'counts' => [
                'active' => SupportSession::query()->where('status', SupportSession::STATUS_ACTIVE)->count(),
                'awaiting_approval' => SupportSession::query()->where('status', SupportSession::STATUS_AWAITING_APPROVAL)->count(),
                'today' => SupportSession::query()->where('created_at', '>=', now()->startOfDay())->count(),
            ],
        ]);
    }

    public function create(): View
    {
        $preauthEnabled = (bool) SettingsRepository::get('support_preauthorization_enabled', false);

        return view('support.sessions.create', [
            // التثبيتات القابلة للدعم — active/maintenance (فحص نهائي خادمي في الـ Action)
            'installations' => Installation::query()
                ->whereIn('status', ['active', 'maintenance'])
                ->with(['customer:id,name', 'product:id,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'uid', 'status', 'customer_id', 'product_id']),
            'agents' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'scopes' => SupportSession::SCOPES,
            'defaultDuration' => (int) SettingsRepository::get('support_session_default_min', 60),
            'maxDuration' => (int) SettingsRepository::get('support_session_max_min', 480),
            'preauthEnabled' => $preauthEnabled,
            // التفويضات المسبقة الصالحة — تظهر فقط عند تفعيل الميزة (§3 معطّل افتراضياً)
            'authorizations' => $preauthEnabled
                ? SupportAuthorization::query()->whereNull('revoked_at')->where('valid_until', '>', now())->with('installation:id,name,uid')->get()
                : collect(),
        ]);
    }

    public function store(StoreSupportSessionRequest $request, RequestSupportSessionAction $action): RedirectResponse
    {
        $validated = $request->validated();

        $session = $action(
            $request->user(),
            Installation::query()->findOrFail($validated['installation_id']),
            (string) $validated['agent_id'],
            (array) $validated['scopes'],
            (string) $validated['reason'],
            (int) $validated['duration'],
            $validated['authorization_id'] ?? null,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('support.sessions.show', $session)
            ->with('status', __('support.session_created'));
    }

    public function show(SupportSession $session): View
    {
        // أحداث الجلسة من support_events + التتبع الكامل من Audit (append-only §4.14)
        $events = $session->events()->orderByDesc('occurred_at')->limit(100)->get();

        $auditTrail = AuditLog::query()
            ->where(function ($query) use ($session): void {
                $query->where('entity_type', SupportSession::class)
                    ->where('entity_id', (string) $session->getKey());
            })
            ->orWhere('support_session_id', (string) $session->getKey())
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get();

        return view('support.sessions.show', [
            'session' => $session->load(['installation:id,name,uid,customer_id,product_id', 'installation.customer:id,name', 'installation.product:id,name', 'agent:id,name', 'requester:id,name', 'authorization']),
            'events' => $events,
            'auditTrail' => $auditTrail,
        ]);
    }

    public function start(Request $request, SupportSession $session, StartSupportSessionAction $action): RedirectResponse
    {
        $action($request->user(), $session, $request->ip(), $request->userAgent());

        return back()->with('status', __('support.session_started'));
    }

    public function cancel(Request $request, SupportSession $session, CancelSupportSessionAction $action): RedirectResponse
    {
        $action($request->user(), $session, $request->ip(), $request->userAgent());

        return redirect()
            ->route('support.sessions.show', $session)
            ->with('status', __('support.session_cancelled'));
    }

    public function end(Request $request, SupportSession $session, EndSupportSessionAction $action): RedirectResponse
    {
        $action($request->user(), $session, $request->ip(), $request->userAgent());

        return back()->with('status', __('support.session_ended'));
    }

    public function terminate(SupportReasonRequest $request, SupportSession $session, TerminateSupportSessionAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $session,
            (string) $request->input('reason'),
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', __('support.session_terminated'));
    }
}
