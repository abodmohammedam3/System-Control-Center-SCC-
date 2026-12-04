<?php

namespace Database\Factories;

use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportApprovalToken>
 */
class SupportApprovalTokenFactory extends Factory
{
    protected $model = SupportApprovalToken::class;

    public function definition(): array
    {
        return [
            'session_id' => SupportSession::factory()->awaitingApproval()->create()->id,
            // Hash لرمز خام — الاختبارات التي تحتاج الرابط الخام تبني رابطاً من الرمز الوارد أدناه
            'token_hash' => hash('sha256', $raw = bin2hex(random_bytes(24))),
            'expires_at' => now()->addHours(24),
        ];
    }

    public function consumed(): static
    {
        return $this->state(fn (array $attributes) => [
            'consumed_at' => now(),
            'decision' => 'approved',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subHour(),
        ]);
    }

    public function forSession(SupportSession $session, ?string $rawToken = null): static
    {
        return $this->state(fn (array $attributes) => [
            'session_id' => $session->id,
            'token_hash' => hash('sha256', $rawToken ?? bin2hex(random_bytes(24))),
        ]);
    }
}
