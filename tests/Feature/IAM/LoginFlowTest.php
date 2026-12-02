<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: رفض الدخول غير المصرح، القفل المؤقت، وتسجيل العمليات دون أسرار.
 */
final class LoginFlowTest extends TestCase
{
    #[Test]
    public function guest_is_redirected_to_login_from_protected_routes(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function valid_login_succeeds_and_is_audited(): void
    {
        $user = User::factory()->withPassword('password-123456')->create();

        $response = $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password-123456',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertSame(0, $user->failed_login_count);

        $this->assertTrue(
            AuditLog::query()->where('action', 'auth.login.success')->where('actor_id', $user->id)->exists(),
        );
    }

    #[Test]
    public function invalid_password_is_rejected_and_audited_without_secrets(): void
    {
        $user = User::factory()->withPassword('password-123456')->create();

        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $user->refresh();
        $this->assertSame(1, $user->failed_login_count);

        $failed = AuditLog::query()->where('action', 'auth.login.failed')->first();
        $this->assertNotNull($failed);
        $this->assertSame('bad_password', $failed->context['reason']);
        $this->assertStringNotContainsString('wrong-password', json_encode($failed->toArray(), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function unknown_email_is_rejected_and_audited(): void
    {
        $this->post(route('login.attempt'), [
            'email' => 'ghost@scc.local',
            'password' => 'whatever-123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertTrue(AuditLog::query()->where('action', 'auth.login.failed')->exists());
    }

    #[Test]
    public function account_locks_after_max_failed_attempts_and_rejects_correct_password(): void
    {
        $max = (int) config('scc.iam.max_failed_logins', 5);
        $user = User::factory()->withPassword('password-123456')->create();

        for ($i = 0; $i < $max; $i++) {
            $this->post(route('login.attempt'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);
        }

        $user->refresh();
        $this->assertSame($max, $user->failed_login_count);
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->isLocked());

        // حتى كلمة المرور الصحيحة تُرفض أثناء القفل
        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password-123456',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame('account_locked', AuditLog::query()->where('action', 'auth.login.failed')->orderByDesc('id')->first()->context['reason']);
    }

    #[Test]
    public function disabled_user_cannot_login(): void
    {
        $user = User::factory()->withPassword('password-123456')->disabled()->create();

        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password-123456',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    #[Test]
    public function disabled_user_session_is_invalidated_on_next_request(): void
    {
        $user = $this->confirmedAdmin();

        $this->asUser($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['status' => 'disabled'])->save();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();

        $this->assertTrue(
            AuditLog::query()->where('action', 'auth.session_invalidated')->exists(),
        );
    }

    #[Test]
    public function logout_is_audited(): void
    {
        $user = $this->confirmedAdmin();

        $this->asUser($user)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertTrue(
            AuditLog::query()->where('action', 'auth.logout')->where('actor_id', $user->id)->exists(),
        );
    }

    #[Test]
    public function no_plain_password_is_stored_in_any_audit_row(): void
    {
        $user = User::factory()->withPassword('super-secret-password')->create();

        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'nope-123']);
        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'super-secret-password']);
        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'nope-123']);

        foreach (AuditLog::query()->get() as $row) {
            $payload = json_encode([$row->old_values, $row->new_values, $row->context], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('super-secret-password', $payload);
        }
    }
}
