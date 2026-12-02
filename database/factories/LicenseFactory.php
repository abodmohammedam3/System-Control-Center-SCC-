<?php

namespace Database\Factories;

use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<License>
 */
class LicenseFactory extends Factory
{
    protected $model = License::class;

    public function definition(): array
    {
        $starts = Carbon::parse('2026-01-01T00:00:00Z');

        return [
            'installation_id' => Installation::factory(),
            'status' => 'draft',
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addYear(),
            'grace_period_days' => 7,
            'limits' => null,
            'features' => null,
            'version' => 1,
            'notes' => null,
        ];
    }

    /** ترخيص نشط موقّع — يتطلب مفتاح توقيع نشط. */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
            'activated_at' => now(),
        ])->afterCreating(function (License $license): void {
            LicenseSigner::sign($license);
        });
    }

    /** ترخيص نشط منتهٍ قريبًا (لمعتبات التنبيه). */
    public function expiringIn(int $days): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
            'starts_at' => now()->utc()->subDays(30),
            'ends_at' => now()->utc()->addDays($days),
            'activated_at' => now(),
        ]);
    }

    /** ترخيص منتهي ضمن فترة السماح. */
    public function inGrace(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'grace',
            'starts_at' => now()->utc()->subDays(40),
            'ends_at' => now()->utc()->subDays(2),
            'grace_started_at' => now()->utc()->subDays(2),
        ]);
    }

    /** ترخيص منتهٍ كليًا (بعد السماح). */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'expired',
            'starts_at' => now()->utc()->subDays(60),
            'ends_at' => now()->utc()->subDays(10),
            'grace_period_days' => 7,
            'grace_started_at' => now()->utc()->subDays(10),
            'expired_at' => now()->utc()->subDays(3),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspend_reason' => 'تعليق مؤقت للاختبار',
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_reason' => 'إبطال للاختبار',
        ]);
    }

    public function withLimits(?int $maxDevices = null, ?int $maxUsers = null): static
    {
        return $this->state(fn (array $attributes) => [
            'limits' => [
                'max_devices' => $maxDevices,
                'max_users' => $maxUsers,
            ],
        ]);
    }
}
