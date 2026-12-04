<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Models\SupportSession;
use Closure;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportSession>
 */
class SupportSessionFactory extends Factory
{
    protected $model = SupportSession::class;

    public function definition(): array
    {
        return [
            // إنشاء التثبيت الافتراضي كسول — لا صفوف شاردة عند تمرير installation_id صراحة
            // (القيمة الخام في attributes تكون قيمة المستدعي أو نفس الإغلاق قبل التوسيع)
            'installation_id' => fn (array $attributes): string => ($attributes['installation_id'] ?? null) instanceof Closure
                ? Installation::factory()->active()->create()->id
                : (string) ($attributes['installation_id'] ?? Installation::factory()->active()->create()->id),
            'requested_by' => User::factory()->withPassword('secret-password-1'),
            'agent_id' => User::factory()->withPassword('secret-password-1'),
            'status' => SupportSession::STATUS_REQUESTED,
            'scopes' => ['view_status'],
            'reason' => 'تشخيص مشكلة اتصال أبلغ عنها العميل',
            'requested_duration_min' => 60,
        ];
    }

    public function awaitingApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_AWAITING_APPROVAL,
            'approval_deadline_at' => now()->addHours(24),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_APPROVED,
            'approved_via' => SupportSession::VIA_APPROVAL_LINK,
            'approved_at' => now(),
            'approval_deadline_at' => now()->addHours(24),
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_ACTIVE,
            'approved_via' => SupportSession::VIA_APPROVAL_LINK,
            'approved_at' => now()->subMinutes(5),
            'approval_deadline_at' => now()->addHours(24),
            'started_at' => now()->subMinutes(5),
            'expires_at' => now()->addMinutes(55),
            'session_token_encrypted' => bin2hex(random_bytes(32)),
        ]);
    }

    /** جلسة تجاوزت مدتها — لبنود الانتهاء التلقائي. */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_ACTIVE,
            'approved_via' => SupportSession::VIA_APPROVAL_LINK,
            'approved_at' => now()->subHours(2),
            'started_at' => now()->subMinutes(120),
            'expires_at' => now()->subMinutes(5),
        ]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_ENDED,
            'started_at' => now()->subHour(),
            'expires_at' => now()->subMinutes(5),
            'ended_at' => now()->subMinutes(5),
            'ended_reason' => SupportSession::END_REASON_AUTO_EXPIRED,
        ]);
    }

    public function terminated(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_TERMINATED,
            'started_at' => now()->subHour(),
            'expires_at' => now()->addMinutes(30),
            'ended_at' => now(),
            'ended_reason' => SupportSession::END_REASON_TERMINATED,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_REJECTED,
            'ended_at' => now(),
            'ended_reason' => 'rejected',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_EXPIRED,
            'approval_deadline_at' => now()->subHours(1),
            'ended_at' => now(),
            'ended_reason' => 'approval_deadline',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_CANCELLED,
            'ended_at' => now(),
            'ended_reason' => 'cancelled',
        ]);
    }

    /** جلسة عبر تفويض مسبق — مسار الميزة المعطلة افتراضياً (§3). */
    public function viaPreauthorization(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SupportSession::STATUS_APPROVED,
            'approved_via' => SupportSession::VIA_PREAUTHORIZATION,
            'approved_at' => now(),
            'approval_deadline_at' => now()->addHours(24),
        ]);
    }

    /** Scopes محددة — لاختبارات لا تجاوز Scopes. */
    public function withScopes(array $scopes): static
    {
        return $this->state(fn (array $attributes) => [
            'scopes' => $scopes,
        ]);
    }

    public function withDuration(int $minutes): static
    {
        return $this->state(fn (array $attributes) => [
            'requested_duration_min' => $minutes,
        ]);
    }
}
