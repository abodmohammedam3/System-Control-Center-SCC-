<?php

namespace Tests\Security;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M1: رفض تعديل Audit — النموذج Append-only ولا توجد مسارات تعديل/حذف.
 */
final class AuditImmutabilityTest extends TestCase
{
    #[Test]
    public function updating_an_audit_row_throws(): void
    {
        $log = AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'test.action',
        ]);

        $this->expectException(\RuntimeException::class);
        $log->update(['action' => 'tampered']);
    }

    #[Test]
    public function deleting_an_audit_row_throws(): void
    {
        $log = AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'test.action',
        ]);

        $this->expectException(\RuntimeException::class);
        $log->delete();
    }

    #[Test]
    public function mass_assignment_update_is_rejected_by_model_guard(): void
    {
        $log = AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'test.action',
        ]);

        $caught = false;

        try {
            AuditLog::query()->whereKey($log->id)->first()->forceFill(['action' => 'tampered'])->save();
        } catch (\RuntimeException) {
            $caught = true;
        }

        $this->assertTrue($caught, 'حفظ صف Audit بتعديل يجب أن يرمي استثناء');
    }

    #[Test]
    public function no_http_route_mutates_audit_logs(): void
    {
        $mutating = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (str_contains($uri, 'audit') && array_intersect(['PUT', 'PATCH', 'DELETE'], $route->methods())) {
                $mutating[] = $uri;
            }
        }

        $this->assertSame([], $mutating, 'لا يجوز وجود مسارات HTTP لتعديل سجل التدقيق');
    }

    #[Test]
    public function audit_index_shows_recorded_events(): void
    {
        $auditor = User::factory()->create();
        $this->giveRole($auditor, 'auditor');

        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'iam.user.created',
        ]);

        $this->asUser($auditor)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('iam.user.created', false);
    }

    #[Test]
    public function csv_export_streams_recorded_actions(): void
    {
        $auditor = User::factory()->create();
        $this->giveRole($auditor, 'auditor');

        AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => 'system',
            'action' => 'auth.login.success',
        ]);

        $response = $this->asUser($auditor)->get(route('audit.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('auth.login.success', $response->streamedContent());
    }

    #[Test]
    public function audit_rows_cannot_be_created_with_updates_only_appends(): void
    {
        $before = AuditLog::query()->count();

        AuditLogger::log('test.append_only_check');

        $this->assertSame($before + 1, AuditLog::query()->count(), 'التدقيق إلحاق فقط: كل عملية تضيف صفاً جديداً');
    }
}
