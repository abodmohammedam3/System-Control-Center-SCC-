<?php

namespace Tests\Feature\Connector;

use App\Connector\Actions\CleanupConnectorDataAction;
use App\Connector\Actions\DetectOfflineInstallationsAction;
use App\Connector\Models\ConnectorCommand;
use App\Connector\Support\NonceStore;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Monitoring\Models\ConnectionStatusHistory;
use App\Modules\Monitoring\Models\Heartbeat;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * اكتشاف الانقطاع والتنظيف — بنود M6: Online ثم Offline، وتاريخ التحوّلات
 * (خطة التنفيذ §8-M6، §4.10، §11).
 */
final class OfflineDetectionTest extends TestCase
{
    use SignsConnectorRequests;

    private const HEARTBEAT_PATH = '/api/connector/v1/heartbeat';

    public function test_online_installation_goes_offline_after_missed_intervals(): void
    {
        $installation = Installation::factory()->active()->create([
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ]);

        $installation->forceFill([
            'connection_status' => 'online',
            'last_heartbeat_at' => now()->subSeconds(901), // > 300 × 3
        ])->save();

        ConnectionStatusHistory::query()->create([
            'installation_id' => $installation->id,
            'status' => 'online',
            'from_at' => now()->subSeconds(1000),
        ]);

        $result = app(DetectOfflineInstallationsAction::class)();

        $this->assertSame(1, $result['checked']);
        $this->assertSame(1, $result['marked_offline']);

        $installation->refresh();
        $this->assertSame('offline', $installation->connection_status);

        // صف تاريخ مغلق للـ online وصف offline جاري
        $this->assertSame(2, ConnectionStatusHistory::query()->where('installation_id', (string) $installation->id)->count());

        $openRow = ConnectionStatusHistory::query()->whereNull('to_at')->first();
        $this->assertNotNull($openRow);
        $this->assertSame('offline', $openRow->status);
    }

    public function test_fresh_heartbeat_stays_online(): void
    {
        $installation = Installation::factory()->active()->create([
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ]);

        $installation->forceFill([
            'connection_status' => 'online',
            'last_heartbeat_at' => now()->subSeconds(200), // < 900
        ])->save();

        $result = app(DetectOfflineInstallationsAction::class)();

        $this->assertSame(1, $result['checked']);
        $this->assertSame(0, $result['marked_offline']);
        $this->assertSame('online', $installation->refresh()->connection_status);
    }

    public function test_detection_is_not_duplicated_on_second_run(): void
    {
        $installation = Installation::factory()->active()->create();
        $installation->forceFill([
            'connection_status' => 'online',
            'last_heartbeat_at' => now()->subSeconds(2000),
        ])->save();

        app(DetectOfflineInstallationsAction::class)();
        $second = app(DetectOfflineInstallationsAction::class)();

        $this->assertSame(0, $second['marked_offline']);
        $this->assertSame(0, $second['checked']); // لم يعد online أصلاً
    }

    public function test_full_cycle_online_offline_online_via_connector_and_scheduler(): void
    {
        $installation = Installation::factory()->create();
        $credential = InstallationCredential::factory()->create([
            'installation_id' => $installation->id,
        ]);

        // 1) نبضة → online
        $body = $this->connectorBody(['health' => 'ok']);
        $headers = $this->signedHeaders($credential, 'POST', self::HEARTBEAT_PATH, $body);
        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);
        $this->assertSame('online', $installation->refresh()->connection_status);

        // 2) لا نبضات → المكتشف المجدول ينقلها offline
        $installation->forceFill(['last_heartbeat_at' => now()->subSeconds(2000)])->save();
        app(DetectOfflineInstallationsAction::class)();
        $this->assertSame('offline', $installation->refresh()->connection_status);

        // 3) عودة الاتصال → online ثانية
        $headers = $this->signedHeaders($credential, 'POST', self::HEARTBEAT_PATH, $body);
        $this->postJson(self::HEARTBEAT_PATH, ['health' => 'ok'], $headers)->assertStatus(200);
        $this->assertSame('online', $installation->refresh()->connection_status);

        $statuses = ConnectionStatusHistory::query()
            ->where('installation_id', (string) $installation->id)
            ->orderBy('from_at')
            ->pluck('status')
            ->all();

        $this->assertSame(['online', 'offline', 'online'], $statuses);
        $this->assertSame(1, Heartbeat::query()->count() >= 2 ? 1 : 0);
    }

    public function test_archived_installations_are_not_marked_offline(): void
    {
        $installation = Installation::factory()->archived()->create();
        $installation->forceFill([
            'connection_status' => 'online',
            'last_heartbeat_at' => now()->subSeconds(5000),
        ])->save();

        $result = app(DetectOfflineInstallationsAction::class)();

        $this->assertSame(1, $result['checked']);
        $this->assertSame(0, $result['marked_offline']);
    }

    public function test_cleanup_expires_stale_commands_and_old_nonces(): void
    {
        $installation = Installation::factory()->active()->create();
        $command = ConnectorCommand::query()->create([
            'installation_id' => $installation->id,
            'type' => 'refresh_license',
            'status' => 'pending',
            'expires_at' => now()->subHour(),
        ]);

        NonceStore::claim('scc_test_key', 'aaaaaaaaaaaa');

        // نقل انتهاء الـ nonce إلى الماضي
        DB::table('api_nonces')->update(['expires_at' => now()->subMinute()]);

        $result = app(CleanupConnectorDataAction::class)();

        $this->assertSame(1, $result['commands_expired']);
        $this->assertSame(1, $result['nonces']);
        $this->assertSame('expired', $command->refresh()->status);
    }

    public function test_cleanup_deletes_heartbeats_older_than_retention(): void
    {
        $installation = Installation::factory()->active()->create();

        Heartbeat::query()->create([
            'installation_id' => $installation->id,
            'received_at' => now()->subDays(200),
            'health' => 'ok',
        ]);
        Heartbeat::query()->create([
            'installation_id' => $installation->id,
            'received_at' => now()->subDay(),
            'health' => 'ok',
        ]);

        app(CleanupConnectorDataAction::class)();

        $this->assertSame(1, Heartbeat::query()->count());
        $this->assertSame(1, Heartbeat::query()->where('received_at', '>', now()->subDays(30))->count());
    }
}
