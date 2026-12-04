<?php

namespace Database\Factories;

use App\Modules\Devices\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    protected $model = Device::class;

    public function definition(): array
    {
        return [
            'device_uid' => 'dev-'.fake()->unique()->lexify('??????????'),
            'type' => fake()->randomElement(Device::TYPES),
            'os_name' => fake()->randomElement(['Ubuntu', 'Android', 'Windows', 'macOS']),
            'os_version' => fake()->randomElement(['22.04', '14', '11', '13.2']),
            'app_version' => '2.4.1',
            'app_user_ref' => null,
            'status' => 'active',
            'first_seen_at' => now()->subDays(2),
            'last_seen_at' => now()->subMinutes(5),
        ];
    }

    public function unregistered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'unregistered',
        ]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'blocked',
            'blocked_at' => now(),
            'block_reason' => 'سبب حظر للاختبار',
        ]);
    }

    /** جهاز لم يُر اتصاله منذ مدة (فلتر «آخر اتصال» §9.2). */
    public function stale(?int $days = 40): static
    {
        return $this->state(fn (array $attributes) => [
            'last_seen_at' => now()->subDays($days),
        ]);
    }

    /** نوع محدد — لفلاتر القائمة. */
    public function ofType(string $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
        ]);
    }

    /** إصدار تطبيق محدد — لفلاتر القائمة. */
    public function withAppVersion(string $appVersion): static
    {
        return $this->state(fn (array $attributes) => [
            'app_version' => $appVersion,
        ]);
    }
}
