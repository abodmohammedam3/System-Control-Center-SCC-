<?php

namespace Tests\Unit\Support;

use App\Modules\Support\Models\SupportEvent;
use App\Modules\Support\Models\SupportSession;
use PHPUnit\Framework\TestCase;

/**
 * آلة حالة جلسة الدعم §6.4 — مسار رئيسي ومسارات جانبية وبطاقة الانتقالات:
 * requested → awaiting_approval → approved → active → ended؛
 * rejected/expired (مهلة الموافقة)/cancelled/terminated نهائية، ولا عودة
 * إلى active بعد ended/expired/terminated. أي انتقال غير مدرج مرفوض.
 */
final class SupportStateMachineTest extends TestCase
{
    public function test_main_path_transitions_are_registered(): void
    {
        $session = new SupportSession(['status' => SupportSession::STATUS_REQUESTED]);

        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_AWAITING_APPROVAL));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_APPROVED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_CANCELLED));

        $session = new SupportSession(['status' => SupportSession::STATUS_AWAITING_APPROVAL]);
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_APPROVED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_REJECTED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_EXPIRED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_CANCELLED));

        $session = new SupportSession(['status' => SupportSession::STATUS_APPROVED]);
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_ACTIVE));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_CANCELLED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_EXPIRED));

        $session = new SupportSession(['status' => SupportSession::STATUS_ACTIVE]);
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_ENDED));
        $this->assertTrue($session->canTransitionTo(SupportSession::STATUS_TERMINATED));
    }

    public function test_illegal_transitions_are_rejected(): void
    {
        // قفزات غير مسجلة
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_REQUESTED]))->canTransitionTo(SupportSession::STATUS_ACTIVE));
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_REQUESTED]))->canTransitionTo(SupportSession::STATUS_ENDED));
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_AWAITING_APPROVAL]))->canTransitionTo(SupportSession::STATUS_ACTIVE));
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_AWAITING_APPROVAL]))->canTransitionTo(SupportSession::STATUS_TERMINATED));
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_APPROVED]))->canTransitionTo(SupportSession::STATUS_ENDED));
        $this->assertFalse((new SupportSession(['status' => SupportSession::STATUS_APPROVED]))->canTransitionTo(SupportSession::STATUS_REJECTED));
    }

    /** «لا يعود أي تبدّل إلى active بعد ended/expired/terminated» (§6.4). */
    public function test_terminal_states_allow_no_transition_back(): void
    {
        foreach (SupportSession::TERMINAL_STATUSES as $status) {
            $session = new SupportSession(['status' => $status]);

            foreach (SupportSession::STATUSES as $target) {
                $this->assertFalse(
                    $session->canTransitionTo($target),
                    "الحالة النهائية [$status] لا تقبل انتقالاً إلى [$target] — §6.4",
                );
            }
        }
    }

    public function test_scopes_are_the_closed_list_without_admin_or_execute(): void
    {
        // القائمة المغلقة حصراً (§7.6) — لا admin_all ولا execute_command
        $this->assertSame([
            'view_status',
            'view_logs_redacted',
            'manage_devices',
            'toggle_maintenance',
            'manage_features',
        ], SupportSession::SCOPES);

        $this->assertNotContains('admin_all', SupportSession::SCOPES);
        $this->assertNotContains('execute_command', SupportSession::SCOPES);
    }

    /** خريطة أنواع أحداث الدعم المغلقة لكل Scope — كل نوع يتبع نطاقاً واحداً. */
    public function test_event_types_map_to_scopes(): void
    {
        $expected = [
            'status.viewed' => 'view_status',
            'logs.viewed' => 'view_logs_redacted',
            'device.unregistered' => 'manage_devices',
            'device.blocked' => 'manage_devices',
            'maintenance.entered' => 'toggle_maintenance',
            'maintenance.exited' => 'toggle_maintenance',
            'feature.enabled' => 'manage_features',
            'feature.disabled' => 'manage_features',
        ];

        foreach ($expected as $type => $scope) {
            $this->assertSame($scope, SupportEvent::scopeForType($type));
        }

        $this->assertNull(SupportEvent::scopeForType('execute_command'));
        $this->assertNull(SupportEvent::scopeForType('admin_all'));
        $this->assertNull(SupportEvent::scopeForType('read_customer_data'));
    }
}
