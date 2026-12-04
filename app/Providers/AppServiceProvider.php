<?php

namespace App\Providers;

use App\Modules\IAM\Services\PermissionRegistrar;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        PermissionRegistrar::register();

        RateLimiter::for('login', function (Request $request) {
            $identity = (string) $request->input('email', 'guest').'|'.(string) $request->ip();

            return [
                Limit::perMinute(10)->by($identity),
            ];
        });

        // M12 — تحدي TOTP: رمز من 6 خانات قابل للكسر بالقوة الغاشمة دون حد محاولات.
        // 5 محاولات/دقيقة لكل (مستخدم + IP) — الرمز الصالح ضمن النافذة يمر، والإغراق
        // يرفض 429 مع بقاء السجل في Audit من داخل VerifyTwoFactorChallenge.
        RateLimiter::for('2fa', function (Request $request) {
            $identity = ((string) ($request->user()?->getAuthIdentifier() ?? 'guest')).'|'.(string) $request->ip();

            return [
                Limit::perMinute(5)->by($identity),
            ];
        });
    }
}
