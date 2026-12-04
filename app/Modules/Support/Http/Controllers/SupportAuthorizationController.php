<?php

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Actions\CreateSupportAuthorizationAction;
use App\Modules\Support\Actions\RevokeSupportAuthorizationAction;
use App\Modules\Support\Http\Requests\StoreSupportAuthorizationRequest;
use App\Modules\Support\Http\Requests\SupportReasonRequest;
use App\Modules\Support\Models\SupportAuthorization;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * التفويضات المسبقة — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §3، §9.2):
 * إنشاء وإلغاء تفويض العميل لتثبيت محدد بصلاحيات ومدة محدتين. الميزة معطّلة
 * افتراضياً (support_preauthorization_enabled=false) — الفحص خادمي في الـ Actions
 * ولا يعتمد على الواجهة (§0.1-7). الصلاحية support.authorizations.manage لا تُمنح
 * لموظف الدعم (تعارض مصالح — يمنح لنفسه تفويضاً دائماً — ADR-023).
 */
final class SupportAuthorizationController
{
    public function index(): View
    {
        return view('support.authorizations.index', [
            'authorizations' => SupportAuthorization::query()
                ->with(['installation:id,name,uid,customer_id', 'installation.customer:id,name', 'creator:id,name', 'revoker:id,name'])
                ->orderByDesc('created_at')
                ->paginate(20),
            'preauthEnabled' => (bool) SettingsRepository::get('support_preauthorization_enabled', false),
            'installations' => Installation::query()
                ->whereIn('status', ['active', 'maintenance'])
                ->with(['customer:id,name', 'product:id,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'uid', 'status', 'customer_id', 'product_id']),
            'scopes' => SupportSession::SCOPES,
        ]);
    }

    public function store(StoreSupportAuthorizationRequest $request, CreateSupportAuthorizationAction $action): RedirectResponse
    {
        $validated = $request->validated();

        $action(
            $request->user(),
            Installation::query()->findOrFail($validated['installation_id']),
            (array) $validated['scopes'],
            Carbon::parse((string) $validated['valid_until']),
            (string) $validated['customer_ref'],
            $validated['notes'] ?? null,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('support.authorizations.index')
            ->with('status', __('support.authorization_created'));
    }

    public function revoke(SupportReasonRequest $request, SupportAuthorization $authorization, RevokeSupportAuthorizationAction $action): RedirectResponse
    {
        $action(
            $request->user(),
            $authorization,
            (string) $request->input('reason'),
            $request->ip(),
            $request->userAgent(),
        );

        return back()->with('status', __('support.authorization_revoked'));
    }
}
