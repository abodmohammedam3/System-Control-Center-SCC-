<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Settings\Services\SettingsRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: الإعدادات — القيم الافتراضية للقسم 11، تحديث بمصفوفة مسموحة، وتدقيق.
 */
final class SettingsTest extends TestCase
{
    #[Test]
    public function default_settings_are_seeded_per_spec_section_11(): void
    {
        $this->assertSame(300, SettingsRepository::get('heartbeat_interval_sec'));
        $this->assertSame(3, SettingsRepository::get('offline_after_missed'));
        $this->assertSame(7, SettingsRepository::get('default_grace_period_days'));
        $this->assertSame(60, SettingsRepository::get('support_session_default_min'));
        $this->assertSame(480, SettingsRepository::get('support_session_max_min'));
        $this->assertSame(24, SettingsRepository::get('support_approval_ttl_hours'));
        $this->assertSame([30, 14, 7, 1], SettingsRepository::get('expiry_alert_days'));
        $this->assertSame(60, SettingsRepository::get('api_rate_limit_per_min'));
        $this->assertSame(300, SettingsRepository::get('clock_skew_sec'));
    }

    #[Test]
    public function admin_can_view_and_update_whitelisted_settings(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->get(route('settings.edit'))->assertOk();

        $this->asUser($admin)->put(route('settings.update'), [
            'settings' => [
                'heartbeat_interval_sec' => 120,
                'expiry_alert_days' => '15,5,1',
            ],
        ])->assertRedirect(route('settings.edit'));

        $this->assertSame(120, SettingsRepository::get('heartbeat_interval_sec'));
        $this->assertSame([15, 5, 1], SettingsRepository::get('expiry_alert_days'));

        $audit = AuditLog::query()->where('action', 'settings.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(300, $audit->old_values['heartbeat_interval_sec']);
        $this->assertSame(120, $audit->new_values['heartbeat_interval_sec']);
    }

    #[Test]
    public function unknown_setting_key_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->put(route('settings.update'), [
            'settings' => ['malicious_key' => 1],
        ])->assertSessionHasErrors('settings.malicious_key');

        $this->assertNull(SettingsRepository::get('malicious_key'));
    }

    #[Test]
    public function out_of_range_value_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->put(route('settings.update'), [
            'settings' => ['heartbeat_interval_sec' => 1],
        ])->assertSessionHasErrors('settings.heartbeat_interval_sec');

        $this->assertSame(300, SettingsRepository::get('heartbeat_interval_sec'));
    }

    #[Test]
    public function non_admin_cannot_update_settings(): void
    {
        $agent = User::factory()->create();
        $this->giveRole($agent, 'support_agent');

        $this->asUser($agent)->put(route('settings.update'), [
            'settings' => ['heartbeat_interval_sec' => 120],
        ])->assertForbidden();

        $this->assertSame(300, SettingsRepository::get('heartbeat_interval_sec'));
    }

    #[Test]
    public function cache_is_invalidated_after_update(): void
    {
        $admin = $this->confirmedAdmin();

        $first = SettingsRepository::get('heartbeat_interval_sec');
        $this->assertSame(300, $first);

        $this->asUser($admin)->put(route('settings.update'), [
            'settings' => ['heartbeat_interval_sec' => 180],
        ]);

        $this->assertSame(180, SettingsRepository::get('heartbeat_interval_sec'));
    }
}
