<?php

namespace Tests\Security;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\IAM\Services\Totp;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * M12 — حد محاولات تحدي TOTP (نتيجة المراجعة الأمنية SECURITY_REVIEW §م12-1):
 * رمز 6 خانات بلا حد محاولات قابل للكسر بالقوة الغاشمة بعد اختراق كلمة المرور —
 * الحد 5 محاولات/دقيقة لكل (مستخدم + IP) يجعل الكسور غير عملية، والرمز الصالح
 * ضمن النافذة يمر، والإغراق يرفض 429 دون قفل دائم أو إفراط قفل مستخدم شرعي.
 */
final class TwoFactorBruteForceTest extends TestCase
{
    #[Test]
    public function six_totp_attempts_within_a_minute_are_rate_limited(): void
    {
        $user = User::factory()->create();

        // مستخدم بلا 2FA مفعّل: كل المحاولات فاشلة (invalid_code) دون تأثر السر
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->asUser($user)
                ->post(route('2fa.verify'), ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        // المحاولة السادسة داخل الدقيقة: 429 — القوة الغاشمة غير عملية
        $this->asUser($user)
            ->post(route('2fa.verify'), ['code' => '000000'])
            ->assertStatus(429);
    }

    #[Test]
    public function valid_code_still_accepted_within_limit(): void
    {
        $user = User::factory()->create();
        $this->asUser($user)->get(route('2fa.setup'))->assertOk();
        $user->refresh();
        $secret = (string) $user->two_factor_secret;

        $this->asUser($user)->post(route('2fa.confirm'), [
            'code' => Totp::codeAt($secret, Totp::stepAt(time())),
        ])->assertRedirect();

        // محاولتان فاشلتان ثم الرمز الصالح للنافذة التالية يمر (لا قفل شامل):
        // confirm الصالح = ضربة واحدة، فاشلتان = ضربتان، الصالح = الرابعة ≤ 5
        $this->asUser($user)->post(route('2fa.verify'), ['code' => '000000'])->assertSessionHasErrors();
        $this->asUser($user)->post(route('2fa.verify'), ['code' => '999999'])->assertSessionHasErrors();

        $this->asUser($user)
            ->post(route('2fa.verify'), ['code' => Totp::codeAt($secret, Totp::stepAt(time()) + 1)])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(1, AuditLog::query()
            ->where('action', 'iam.2fa.challenge_success')
            ->where('actor_id', $user->id)
            ->count());
    }

    #[Test]
    public function confirm_endpoint_is_rate_limited_too(): void
    {
        $user = User::factory()->create();
        $this->asUser($user)->get(route('2fa.setup'))->assertOk();
        $user->refresh();
        $secret = (string) $user->two_factor_secret;

        // confirm الصالح (ضربة 1) — إعداد سر مسروق ضمن جلسة لا يُكسر بالغرق
        $this->asUser($user)->post(route('2fa.confirm'), [
            'code' => Totp::codeAt($secret, Totp::stepAt(time())),
        ])->assertRedirect();

        for ($attempt = 2; $attempt <= 5; $attempt++) {
            $this->asUser($user)->post(route('2fa.confirm'), ['code' => '000000']);
        }

        $this->asUser($user)
            ->post(route('2fa.confirm'), ['code' => '000000'])
            ->assertStatus(429);
    }
}
