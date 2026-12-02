<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\IAM\Actions\ConfirmTwoFactor;
use App\Modules\IAM\Actions\EnableTwoFactor;
use App\Modules\IAM\Services\Totp;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * تدفق 2FA: تفعيل إجباري لمدير المنصة، تحدي عند الدخول، رموز الاسترداد الأحادية،
 * حماية إعادة الاستخدام، والتعطيل المحمي بكلمة المرور.
 */
final class TwoFactorFlowTest extends TestCase
{
    #[Test]
    public function platform_admin_without_2fa_is_forced_to_setup(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertRedirect(route('2fa.setup'));
    }

    #[Test]
    public function user_without_forced_role_skips_setup(): void
    {
        $agent = User::factory()->create();
        $this->giveRole($agent, 'support_agent');

        $this->actingAs($agent)
            ->get(route('dashboard'))
            ->assertOk();
    }

    #[Test]
    public function enable_then_confirm_flow_generates_recovery_codes_once(): void
    {
        $user = User::factory()->create();

        $this->asUser($user)->get(route('2fa.setup'))->assertOk();

        $user->refresh();
        $secret = $user->two_factor_secret;
        $this->assertNotNull($secret);
        $this->assertNull($user->two_factor_enabled_at);

        $code = Totp::codeAt($secret, Totp::stepAt(time()));

        $response = $this->asUser($user)->post(route('2fa.confirm'), ['code' => $code]);
        $response->assertRedirect(route('2fa.codes'));

        $user->refresh();
        $this->assertNotNull($user->two_factor_enabled_at);
        $this->assertCount((int) config('scc.iam.recovery_codes_count', 8), $user->two_factor_recovery_codes);

        $this->assertTrue(AuditLog::query()->where('action', 'iam.2fa.enabled')->where('actor_id', $user->id)->exists());
    }

    #[Test]
    public function login_with_2fa_requires_challenge(): void
    {
        $user = $this->platformAdmin();

        // تفعيل 2FA
        app(EnableTwoFactor::class)($user);
        $user->refresh();
        $secret = $user->two_factor_secret;
        $step = Totp::stepAt(time());
        $this->asUser($user)->post(route('2fa.confirm'), ['code' => Totp::codeAt($secret, $step)]);

        $this->app['session.store']->flush();
        auth()->logout();

        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'secret-password-1',
        ])->assertRedirect(route('2fa.challenge'));

        // رمز خاطئ يُرفض
        $this->post(route('2fa.verify'), ['code' => '000001'])
            ->assertSessionHasErrors('code');

        // رمز صحيح (خطوة لاحقة تفادي إعادة الاستخدام) يفتح اللوحة
        $nextStep = Totp::stepAt(time()) + 1;

        $this->post(route('2fa.verify'), ['code' => Totp::codeAt($secret, $nextStep)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function totp_code_cannot_be_reused_between_challenges(): void
    {
        $user = $this->platformAdmin();

        app(EnableTwoFactor::class)($user);
        $user->refresh();
        $secret = $user->two_factor_secret;
        $step = Totp::stepAt(time());
        $this->asUser($user)->post(route('2fa.confirm'), ['code' => Totp::codeAt($secret, $step)]);

        $code = Totp::codeAt($secret, Totp::stepAt(time()) + 1);

        $this->asUser($user)->post(route('2fa.verify'), ['code' => $code]);
        $this->assertTrue($this->app['session.store']->has('iam.2fa.confirmed_at'));

        $this->app['session.store']->forget('iam.2fa.confirmed_at');

        // نفس الرمز مرة ثانية — مرفوض
        $this->asUser($user)->post(route('2fa.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    #[Test]
    public function recovery_code_works_exactly_once(): void
    {
        $user = $this->platformAdmin();

        app(EnableTwoFactor::class)($user);
        $user->refresh();
        $secret = $user->two_factor_secret;
        $step = Totp::stepAt(time());

        $this->asUser($user)->post(route('2fa.confirm'), ['code' => Totp::codeAt($secret, $step)]);

        // نولّد رموزاً جديدة بقيم معروفة عبر regenerate مع كلمة المرور
        $codes = app(ConfirmTwoFactor::class)->regenerate($user, 'secret-password-1');

        $this->asUser($user)->post(route('2fa.verify'), ['code' => $codes[0]]);
        $this->assertTrue($this->app['session.store']->has('iam.2fa.confirmed_at'));

        $this->app['session.store']->forget('iam.2fa.confirmed_at');

        // الاستخدام الثاني للرمز نفسه مرفوض
        $this->asUser($user)->post(route('2fa.verify'), ['code' => $codes[0]])
            ->assertSessionHasErrors('code');

        $this->assertTrue(AuditLog::query()->where('action', 'iam.2fa.recovery_code_used')->exists());
    }

    #[Test]
    public function disable_requires_correct_password_and_code(): void
    {
        $user = $this->platformAdmin();

        app(EnableTwoFactor::class)($user);
        $user->refresh();
        $secret = $user->two_factor_secret;
        $step = Totp::stepAt(time());
        $this->asUser($user)->post(route('2fa.confirm'), ['code' => Totp::codeAt($secret, $step)]);

        // كلمة مرور خاطئة (الرمز ضمن النافذة وخطوته أبعد من آخر خطوة مستخدمة)
        $this->asUser($user)->post(route('2fa.disable'), [
            'current_password' => 'wrong-password',
            'code' => Totp::codeAt($secret, Totp::stepAt(time()) + 1),
        ])->assertSessionHasErrors('current_password');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());

        // كلمة مرور صحيحة ورمز صالح
        $this->asUser($user)->post(route('2fa.disable'), [
            'current_password' => 'secret-password-1',
            'code' => Totp::codeAt($secret, Totp::stepAt(time()) + 1),
        ])->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertTrue(AuditLog::query()->where('action', 'iam.2fa.disabled')->exists());
    }
}
