<?php

namespace App\Modules\IAM\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تغيير حالة المستخدم (active/disabled) — سبب إلزامي، بلا حذف فعلي أبداً.
 * تعطيل المستخدم يبطل جلساته فوراً ويسجل في Audit.
 */
final class SetUserStatusAction
{
    public function __invoke(User $actor, User $user, string $status, string $reason): User
    {
        if (! in_array($status, ['active', 'disabled'], true)) {
            throw ValidationException::withMessages([
                'status' => __('iam.users.invalid_status'),
            ]);
        }

        if ($actor->id === $user->id) {
            AuditLogger::log('iam.user.self_escalation_blocked', User::class, (string) $user->id, null, null, [
                'attempted' => ['status' => $status],
            ]);

            throw ValidationException::withMessages([
                'status' => __('iam.users.self_escalation_blocked'),
            ]);
        }

        $old = $user->status;

        $user->forceFill(['status' => $status])->save();

        if ($status === 'disabled') {
            // بطلان جلسات المستخدم المعطّل فوراً (التحقق في الخادم عبر وسيط user.active أيضاً)
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        AuditLogger::log('iam.user.status_changed', User::class, (string) $user->id, [
            'status' => $old,
        ], [
            'status' => $status,
        ], [
            'reason' => $reason,
        ], request()?->ip(), request()?->userAgent());

        return $user;
    }
}
