<?php

namespace Database\Factories;

use App\Modules\Installations\Models\Installation;
use App\Modules\Subscriptions\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        $start = Carbon::parse('2026-01-01T00:00:00Z');

        return [
            'installation_id' => Installation::factory(),
            'license_id' => null,
            'status' => 'active',
            'period_start' => $start,
            'period_end' => $start->copy()->addYear(),
            'external_ref' => null,
            'notes' => null,
        ];
    }

    /** اشتراك منتهٍ كليًا. */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'period_start' => now()->utc()->subDays(60),
            'period_end' => now()->utc()->subDays(5),
            'status' => 'expired',
        ]);
    }

    /** اشتراك ملغى. */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'cancelled',
        ]);
    }

    /** اشتراك ينتهي بعدد أيام محدد. */
    public function endingIn(int $days): static
    {
        return $this->state(fn (array $attributes) => [
            'period_start' => now()->utc()->subDays(30),
            'period_end' => now()->utc()->addDays($days),
        ]);
    }
}
