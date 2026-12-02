<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * الصفحة الرئيسية تحوّل الضيوف إلى تسجيل الدخول ولوحة التحكم للمصادَقين.
     */
    public function test_the_application_root_redirects_to_login_for_guests(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_the_application_root_serves_dashboard_for_authenticated_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }
}
