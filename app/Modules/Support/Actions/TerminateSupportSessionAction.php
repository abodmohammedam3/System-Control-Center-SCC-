<?php

namespace App\Modules\Support\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الإنهاء اليدوي الإداري للجلسة — M8 (§6.4: active → terminated؛ §9.2: الإنهاء اليدوي).
 * يصرف أمر end_support_session من القائمة البيضاء المغلقة (§7.4) في نفس المعاملة
 * ليوقف النظام المستهدف رمز الجلسة محلياً. صلاحية خاصة support.terminate.
 */
final class TerminateSupportSessionAction
{
    public function __invoke(User $actor, SupportSession $session, string $reason, ?string $ip = null, ?string $userAgent = null): SupportSession
    {
        return DB::transaction(function () use ($actor, $session, $reason, $ip, $userAgent): SupportSession {
            $fresh = SupportSession::query()->findOrFail($session->getKey());

            if (! $fresh->canTransitionTo(SupportSession::STATUS_TERMINATED)) {
                AuditLogger::log('support.session.status_rejected', SupportSession::class, (string) $fresh->getKey(), [
                    'status' => $fresh->status,
                ], [
                    'attempted' => SupportSession::STATUS_TERMINATED,
                ], [
                    'operation' => 'terminate',
                    'reason' => $reason,
                ], $ip, $userAgent, null, $actor);

                throw ValidationException::withMessages([
                    'status' => __('support.invalid_transition', ['from' => $fresh->status, 'to' => SupportSession::STATUS_TERMINATED]),
                ]);
            }

            // الإنهاء اليدوي يوقف الرمز — يُفرَّغ هنا وأمر end_support_session محلياً (§7.6)
            $fresh->forceFill([
                'status' => SupportSession::STATUS_TERMINATED,
                'ended_at' => now(),
                'ended_by' => $actor->getAuthIdentifier(),
                'ended_reason' => SupportSession::END_REASON_TERMINATED,
                'session_token_encrypted' => null,
            ])->save();

            // أمر القائمة البيضاء يوقف رمز الجلسة محلياً في النظام المستهدف (§7.4/§7.6)
            ConnectorCommand::query()->create([
                'installation_id' => $fresh->installation_id,
                'type' => 'end_support_session',
                'payload' => [
                    'session_id' => (string) $fresh->getKey(),
                    'reason' => mb_substr($reason, 0, 200),
                ],
                'status' => 'pending',
                'created_by' => $actor->getAuthIdentifier(),
                'expires_at' => now()->addHours(24),
            ]);

            AuditLogger::log('support.session.terminated', SupportSession::class, (string) $fresh->getKey(), [
                'status' => $fresh->getOriginal('status'),
            ], [
                'status' => SupportSession::STATUS_TERMINATED,
                'ended_reason' => SupportSession::END_REASON_TERMINATED,
            ], [
                'reason' => mb_substr($reason, 0, 200),
                'installation_uid' => $fresh->installation?->uid,
                'end_support_session_command' => true,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
