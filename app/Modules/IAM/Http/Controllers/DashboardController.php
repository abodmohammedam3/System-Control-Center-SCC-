<?php

namespace App\Modules\IAM\Http\Controllers;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\IAM\Models\Role;
use Illuminate\View\View;

/**
 * لوحة تحكم مبدئية لـ M1 — اللوحة الكاملة (بطاقات، تنبيهات، Cache 60 ثانية) تنفذ في M10.
 */
final class DashboardController
{
    public function __invoke(): View
    {
        return view('dashboard.index', [
            'usersTotal' => User::query()->count(),
            'usersActive' => User::query()->where('status', 'active')->count(),
            'rolesCount' => Role::query()->count(),
            'twoFactorCount' => User::query()->whereNotNull('two_factor_enabled_at')->count(),
            'recentAudit' => AuditLog::query()->orderByDesc('occurred_at')->orderByDesc('id')->limit(10)->get(),
        ]);
    }
}
