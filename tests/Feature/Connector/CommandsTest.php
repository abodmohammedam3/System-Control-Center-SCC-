<?php

namespace Tests\Feature\Connector;

use App\Connector\Actions\QueueConnectorCommandAction;
use App\Connector\Models\ConnectorCommand;
use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * Polling الأوامر وتقارير النتائج — بنود M6 الصريحة:
 * تكرار أمر، القائمة البيضاء، الإسحاب delivered مرة واحدة، الأوامر المنتهية.
 */
final class CommandsTest extends TestCase
{
    use SignsConnectorRequests;

    private const POLL_PATH = '/api/connector/v1/commands';

    private const RESULT_PATH = '/api/connector/v1/commands/%s/result';

    private Installation $installation;

    private InstallationCredential $credential;

    private QueueConnectorCommandAction $queue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
        $this->queue = app(QueueConnectorCommandAction::class);
    }

    public function test_polling_returns_pending_commands_and_marks_delivered_once(): void
    {
        $admin = User::factory()->create();
        $first = $this->queue($admin, 'refresh_license');
        $second = $this->queue($admin, 'check_for_update', ['target' => 'latest']);

        $headers = $this->signedHeaders($this->credential, 'GET', self::POLL_PATH);

        $response = $this->get(self::POLL_PATH, $headers)
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $commands = $response->json('data.commands');
        $this->assertCount(2, $commands);
        $this->assertSame($first->id, $commands[0]['id']); // الأقدم أولاً
        $this->assertSame('delivered', $commands[0]['status']);
        $this->assertSame('check_for_update', $commands[1]['type']);
        $this->assertSame(['target' => 'latest'], $commands[1]['payload']);

        $first->refresh();
        $this->assertSame('delivered', $first->status);
        $this->assertNotNull($first->delivered_at);

        // إسحاب ثانٍ قبل تقرير النتيجة يعيد نفس الأوامر (منع الفقد بعد انهيار Connector)
        $headers2 = $this->signedHeaders($this->credential, 'GET', self::POLL_PATH);
        $again = $this->get(self::POLL_PATH, $headers2)->assertStatus(200);
        $this->assertCount(2, $again->json('data.commands'));

        // لكن سجل التسليم لم يتضاعف — delivered مرة واحدة
        $deliveryAudits = AuditLog::query()->where('action', 'connector.command.delivered')->count();
        $this->assertSame(2, $deliveryAudits);
    }

    public function test_result_reporting_updates_command_and_audits(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'send_diagnostics_snapshot');

        $payload = ['status' => 'succeeded', 'result' => ['snapshot_kb' => 12]];
        $path = sprintf(self::RESULT_PATH, $command->id);
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        $this->postJson($path, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.command.status', 'succeeded')
            ->assertJsonPath('data.command.type', 'send_diagnostics_snapshot')
            ->assertJsonPath('data.idempotent_replay', false);

        $command->refresh();
        $this->assertSame('succeeded', $command->status);
        $this->assertSame(['snapshot_kb' => 12], $command->result);
        $this->assertNotNull($command->result_at);

        $this->assertTrue(
            AuditLog::query()->where('action', 'connector.command.result')
                ->where('entity_id', (string) $command->id)->exists(),
        );
    }

    public function test_repeated_result_on_terminal_command_is_idempotent_no_duplicate(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'refresh_license');

        $path = sprintf(self::RESULT_PATH, $command->id);
        $payload = ['status' => 'succeeded', 'result' => ['refreshed' => true]];

        $send = function () use ($path, $payload) {
            $body = $this->connectorBody($payload);
            $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

            return $this->postJson($path, $payload, $headers);
        };

        $first = $send()->assertStatus(200);
        $second = $send()->assertStatus(200); // بند M6: تكرار أمر

        $this->assertFalse($first->json('data.idempotent_replay'));
        $this->assertTrue($second->json('data.idempotent_replay'));
        $this->assertSame($first->json('data.command.status'), $second->json('data.command.status'));

        // لا ازدواج في تدقيق النتيجة
        $resultAudits = AuditLog::query()->where('action', 'connector.command.result')->count();
        $this->assertSame(1, $resultAudits);
    }

    public function test_failed_result_is_recorded(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'check_for_update');

        $payload = ['status' => 'failed', 'result' => ['error' => 'network_unreachable']];
        $path = sprintf(self::RESULT_PATH, $command->id);
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        $this->postJson($path, $payload, $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.command.status', 'failed');
    }

    public function test_result_for_command_of_another_installation_is_not_found(): void
    {
        $other = Installation::factory()->active()->create();
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'refresh_license', null, $other);

        $path = sprintf(self::RESULT_PATH, $command->id);
        $payload = ['status' => 'succeeded'];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        $this->postJson($path, $payload, $headers)
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');

        $this->assertSame('pending', $command->refresh()->status);
    }

    public function test_result_after_expiry_is_command_expired(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'refresh_license');
        $command->forceFill(['expires_at' => now()->subMinute()])->save();

        $path = sprintf(self::RESULT_PATH, $command->id);
        $payload = ['status' => 'succeeded'];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        $this->postJson($path, $payload, $headers)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'COMMAND_EXPIRED');

        $this->assertSame('expired', $command->refresh()->status);
    }

    public function test_invalid_result_status_is_validation_error(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'refresh_license');

        $path = sprintf(self::RESULT_PATH, $command->id);
        $payload = ['status' => 'kind_of_worked'];
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        $this->postJson($path, $payload, $headers)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_non_whitelisted_command_type_is_rejected(): void
    {
        $admin = User::factory()->create();

        $this->expectException(ValidationException::class);

        $this->queue($admin, 'execute_shell_command');
    }

    public function test_command_payload_over_limit_is_rejected(): void
    {
        $admin = User::factory()->create();

        $this->expectException(ValidationException::class);

        $this->queue($admin, 'send_diagnostics_snapshot', ['blob' => str_repeat('x', 5000)]);
    }

    public function test_command_idempotency_key_prevents_duplicates(): void
    {
        $admin = User::factory()->create();
        $first = $this->queue($admin, 'refresh_license', null, $this->installation, 'cmd-key-001');

        $this->expectException(UniqueConstraintViolationException::class);

        ConnectorCommand::query()->create([
            'installation_id' => $this->installation->id,
            'type' => 'refresh_license',
            'status' => 'pending',
            'idempotency_key' => 'cmd-key-001',
            'created_by' => $admin->id,
        ]);
    }

    public function test_queued_command_is_audited(): void
    {
        $admin = User::factory()->create();
        $command = $this->queue($admin, 'enter_maintenance');

        $this->assertTrue(
            AuditLog::query()->where('action', 'connector.command.queued')
                ->where('entity_id', (string) $command->id)
                ->where('actor_type', 'user')->exists(),
        );
    }

    private function queue(User $admin, string $type, ?array $payload = null, ?Installation $installation = null, ?string $idempotencyKey = null): ConnectorCommand
    {
        return ($this->queue)($admin, $installation ?? $this->installation, $type, $payload, $idempotencyKey ?? '');
    }
}
