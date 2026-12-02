<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: رفض الدخول غير المصرح — الحد الأدنى للتحقق الخادمي ومحدد المعدل.
 */
final class UnauthorizedAccessTest extends TestCase
{
    #[Test]
    public function login_is_rejected_without_credentials(): void
    {
        $this->post(route('login.attempt'), [])->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    #[Test]
    public function login_is_rejected_with_invalid_email_format(): void
    {
        $this->post(route('login.attempt'), [
            'email' => 'not-an-email',
            'password' => 'some-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    #[Test]
    public function wrong_password_cannot_authenticate(): void
    {
        $user = User::factory()->withPassword('password-123456')->create();

        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'wrong-password-1',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    #[Test]
    public function login_route_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('login.attempt'), [
                'email' => $user->email,
                'password' => 'whatever-password',
            ]);
        }

        // المحاولة الحادية عشرة تُعنَّق بـ 429 (ThrottleRequests)
        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'whatever-password',
        ])->assertStatus(429);
    }
}
