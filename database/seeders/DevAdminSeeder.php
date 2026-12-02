<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\IAM\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * بذر مدير منصة للتطوير المحلي فقط — لا يعمل إلا عند ضبط SCC_SEED_DEMO_ADMIN=true.
 * بلا كلمات مرور ثابتة في الكود: إن لم تضبط SCC_ADMIN_PASSWORD يولَّد عشوائياً ويُطبع مرة واحدة.
 */
class DevAdminSeeder extends Seeder
{
    public function run(): void
    {
        // env() يحوّل "true" إلى bool في Laravel — نقبل الصيغ المنطقية والنصية
        if (! filter_var(env('SCC_SEED_DEMO_ADMIN', false), FILTER_VALIDATE_BOOL)) {
            $this->command?->warn('SCC_SEED_DEMO_ADMIN غير مفعّل — لم يُنشأ أي مستخدم.');

            return;
        }

        $email = env('SCC_ADMIN_EMAIL', 'admin@scc.local');
        $password = env('SCC_ADMIN_PASSWORD') ?? bin2hex(random_bytes(12));

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Platform Admin (Dev)',
                'password' => Hash::make($password),
                'status' => 'active',
            ],
        );

        $role = Role::query()->where('name', 'platform_admin')->first();

        if ($role !== null) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        }

        // طباعة مرة واحدة فقط — لا يُخزَّن السر في أي ملف أو سجل.
        $this->command?->info("Admin created: {$email} / {$password} — احفظه الآن، لن يُعرض مجدداً.");
    }
}
