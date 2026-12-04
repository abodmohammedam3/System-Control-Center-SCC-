<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpdateApproval>
 */
class UpdateApprovalFactory extends Factory
{
    protected $model = UpdateApproval::class;

    public function definition(): array
    {
        return [
            'installation_id' => Installation::factory()->active()->create()->id,
            'release_id' => Release::factory()->released(),
            'status' => UpdateApproval::STATUS_PENDING,
            'requested_by' => User::factory()->withPassword('secret-password-1'),
            'approved_at' => null,
            'approved_via' => null,
            'approval_deadline_at' => now()->addHours(72),
            'consumed_at' => null,
            'decided_ip' => null,
            'cancelled_by' => null,
            'cancel_reason' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateApproval::STATUS_APPROVED,
            'approved_at' => now(),
            'approved_via' => UpdateApproval::VIA_APPROVAL_LINK,
            'decided_ip' => '203.0.113.10',
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateApproval::STATUS_REJECTED,
            'decided_ip' => '203.0.113.10',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateApproval::STATUS_EXPIRED,
            'approval_deadline_at' => now()->subHour(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateApproval::STATUS_CANCELLED,
            'cancelled_by' => User::factory()->withPassword('secret-password-1'),
            'cancel_reason' => 'إلغاء بناءً على طلب العميل',
        ]);
    }

    public function consumed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UpdateApproval::STATUS_APPROVED,
            'approved_at' => now()->subHour(),
            'approved_via' => UpdateApproval::VIA_APPROVAL_LINK,
            'consumed_at' => now()->subMinutes(30),
        ]);
    }

    public function pastDeadline(): static
    {
        return $this->state(fn (array $attributes) => [
            'approval_deadline_at' => now()->subHour(),
        ]);
    }
}
