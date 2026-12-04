<?php

use App\Connector\Actions\CleanupConnectorDataAction;
use App\Connector\Actions\DetectOfflineInstallationsAction;
use App\Modules\Licensing\Actions\EvaluateLicenseStatusAction;
use App\Modules\Licensing\Models\License;
use App\Modules\Subscriptions\Actions\EvaluateSubscriptionStatusAction;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Support\Actions\ExpireSupportSessionsAction;
use App\Modules\Updates\Actions\ExpireUpdateApprovalsAction;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// اكتشاف الانقطاع كل دقيقة (خطة التنفيذ §4.10/§11، مواصفات البناء §6.5):
// التحوّل online → offline يُسجل مرة واحدة لكل تحول في connection_status_history.
Schedule::call(fn (): array => app(DetectOfflineInstallationsAction::class)())
    ->everyMinute()
    ->name('connector.offline-detection')
    ->withoutOverlapping();

// تنظيف بيانات القناة يومياً (خطة التنفيذ §11): nonces، idempotency،
// heartbeats وفق الاحتفاظ، تاريخ الاتصال بعد سنتين، وأوامر تجاوزت مهلتها → expired.
Schedule::call(fn (): array => app(CleanupConnectorDataAction::class)())
    ->daily()
    ->name('connector.cleanup')
    ->onOneServer()
    ->withoutOverlapping();

// فحص انتهاء التراخيص يوميًا (خطة التنفيذ §11): انتقالات السماح/الانتهاء
// والتنبيهات عند عتبات 30/14/7/1 يومًا — كل الانتقالات آلية عبر Actions فقط.
Schedule::call(function (): void {
    License::query()
        ->whereIn('status', ['active', 'grace'])
        ->chunkById(200, function ($licenses): void {
            foreach ($licenses as $license) {
                app(EvaluateLicenseStatusAction::class)(null, $license);
            }
        });
})->daily()->name('licensing.daily-evaluation')->onOneServer()->withoutOverlapping();

// فحص انتهاء اشتراكات الفترة يوميًا (خطة التنفيذ §11)
Schedule::call(function (): void {
    Subscription::query()
        ->where('status', 'active')
        ->where('period_end', '<', now())
        ->chunkById(200, function ($subscriptions): void {
            foreach ($subscriptions as $subscription) {
                app(EvaluateSubscriptionStatusAction::class)(null, $subscription);
            }
        });
})->daily()->name('subscriptions.daily-evaluation')->onOneServer()->withoutOverlapping();

// انتهاء جلسات الدعم تلقائياً كل دقيقة — M8 (خطة التنفيذ §8-M8: انتهاء تلقائي؛ §11):
// طلبات لم يُقرر فيها خلال مهلة الرابط → expired، ومعتمدة لم تبدأ خلال المهلة →
// expired، ونشطة تجاوزت مدتها → ended مع أمر end_support_session للنظام المستهدف.
Schedule::call(fn (): array => app(ExpireSupportSessionsAction::class)())
    ->everyMinute()
    ->name('support.auto-expiry')
    ->withoutOverlapping();

// انتهاء موافقات التحديث المعلقة كل دقيقة — M9 (خطة التنفيذ §4.13؛ §11):
// pending تجاوزت approval_deadline_at دون قرار → expired — لا يبدأ تحديث
// بموافقة منتهية (بنود M9: لا تثبيت صامت).
Schedule::call(fn (): int => app(ExpireUpdateApprovalsAction::class)())
    ->everyMinute()
    ->name('updates.approval-expiry')
    ->withoutOverlapping();

// نسخة احتياطية يومية لقاعدة SCC (M12 — خطة التنفيذ §11 Backup و§M12):
// نسخة منطقية كاملة مع manifest وسياسة احتفاظ — RUNBOOK §8 يوثق الاستعادة
// والفصل عن الخادم الأساسي واختبار الاستعادة الدوري.
Schedule::command('scc:backup')
    ->dailyAt('01:30')
    ->name('scc.backup')
    ->onOneServer()
    ->withoutOverlapping()
    ->onFailure(function (): void {
        logger()->error('SCC daily backup failed — check scc:backup output and disk availability.');
    });

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
