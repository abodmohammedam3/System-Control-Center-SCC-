<?php

use App\Exports\DemoItemsExport;
use App\Jobs\ArchiveDemoItems;
use App\Models\DemoItem;
use App\Models\DemoItemArchive;
use App\Models\DemoTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\License\LicenseVerifier;
use Scc\Connector\Tenancy\TenantConnectionNotFoundException;
use Scc\Connector\Tenancy\TenantConnectionResolver;
use Scc\Connector\Tenancy\TenantContext;
use Scc\Connector\Tenancy\TenantContextRequiredException;
use Scc\Connector\Tenancy\TenantExportResult;
use Scc\Connector\Tenancy\TenantIsolationViolationException;

/**
 * Demo Target App — أوامر إثبات قناة SCC Connector (خطة التنفيذ §8-M6:
 * «Demo App يتصل فعلياً ويظهر Online/Offline»).
 *
 * الإعداد: انسخ .env.example إلى .env ثم اضبط SCC_BASE_URL وSCC_KEY_ID وSCC_SECRET
 * من صفحة التثبيت في SCC (السر يُعرض مرة واحدة).
 */
if (! class_exists(SccConnectorClient::class)) {
    return; // الحزمة غير مثبتة بعد — composer install
}

$scc = fn (): SccConnectorClient => app(SccConnectorClient::class);

Artisan::command('scc:handshake', function () use ($scc): void {
    $response = $scc()->handshake([
        ['name' => 'Demo Core API', 'type' => 'backend_api', 'version' => '1.0.0'],
        ['name' => 'Demo Web', 'type' => 'web'],
    ], [
        'php_version' => PHP_VERSION,
        'os' => PHP_OS_FAMILY,
    ]);

    $this->table(['field', 'value'], [
        ['ok', var_export($response['ok'], true)],
        ['installation_status', $response['data']['installation']['status'] ?? '-'],
        ['activated', var_export($response['data']['installation']['activated'] ?? false, true)],
        ['heartbeat_interval_sec', $response['data']['settings']['heartbeat_interval_sec'] ?? '-'],
        ['license_kid', $response['data']['license']['kid'] ?? '-'],
    ]);
})->purpose('أول ربط مع SCC — Handshake');

Artisan::command('scc:heartbeat {--health=ok}', function (string $health) use ($scc): void {
    // نبضة انتهازية تحمل آخر kid معروف محلياً إن وُجد (يقلل العرض)
    $knownKid = null;

    if (is_file(storage_path('app/scc-license.json'))) {
        $knownKid = json_decode((string) file_get_contents(storage_path('app/scc-license.json')), true)['kid'] ?? null;
    }

    $response = $scc()->heartbeat([
        'health' => in_array($health, ['ok', 'degraded'], true) ? $health : 'ok',
        'connector_version' => '1.0.0',
        'app_version' => '1.0.0',
        'license_kid' => $knownKid,
    ]);

    $this->info($response['ok']
        ? 'Heartbeat sent — installation: '.($response['data']['installation']['status'] ?? '?')
            .', connection: '.($response['data']['installation']['connection_status'] ?? '?')
        : 'Heartbeat rejected: '.($response['error']['code'] ?? '?'));
})->purpose('إرسال نبضة واحدة');

Artisan::command('scc:license', function () use ($scc): void {
    $response = $scc()->fetchLicense();

    if (! $response['ok']) {
        $this->error('License fetch failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $publicKey = hex2bin((string) $response['data']['public_key']);
    $decision = LicenseVerifier::verify(
        (string) $response['data']['license']['token'],
        (string) $publicKey,
        null,
        null, // الربط اختياري هنا — يمكن ضبط uid المحلي للتحقق الصارم
    );

    file_put_contents(storage_path('app/scc-license.json'), json_encode([
        'kid' => $response['data']['license']['kid'],
        'token' => $response['data']['license']['token'],
        'public_key' => $response['data']['public_key'],
    ]));

    $this->table(['field', 'value'], [
        ['kid', $response['data']['license']['kid']],
        ['status (SCC)', $response['data']['license']['status']],
        ['local decision', $decision->decision],
        ['operational', var_export($decision->isOperational(), true)],
        ['stored locally', storage_path('app/scc-license.json')],
    ]);
})->purpose('جلب أحدث ترخيص موقّع والتحقق المحلي منه');

Artisan::command('scc:poll', function () use ($scc): void {
    $response = $scc()->pollCommands();

    if (! $response['ok']) {
        $this->error('Poll failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $commands = $response['data']['commands'] ?? [];

    if ($commands === []) {
        $this->info('No pending commands.');

        return;
    }

    foreach ($commands as $command) {
        // محاكاة تنفيذ الأمر — القائمة البيضاء المغلقة فقط، بلا أي تنفيذ نصي
        $result = ['handled' => true, 'type' => $command['type']];

        $report = $scc()->reportCommandResult($command['id'], 'succeeded', $result);

        $this->info($command['id'].' ['.$command['type'].'] → '.($report['ok'] ? $report['data']['command']['status'] : 'report_failed'));
    }
})->purpose('سحب الأوامر المعلقة وتقرير نتائجها');

Artisan::command('scc:loop {--times=3} {--sleep=30}', function (int $times, int $sleep): void {
    // حلقة مراقبة قصيرة تثبت Online ثم توقف للسماح بـ Offline عند التوقف
    $this->info('Running '.$times.' heartbeats with '.$sleep.'s sleep — Ctrl+C للتوقف وترك التثبيت ينقطع.');

    for ($i = 0; $i < $times; $i++) {
        $this->call('scc:heartbeat');
        $this->call('scc:poll');

        if ($i < $times - 1) {
            sleep(max(2, $sleep));
        }
    }
})->purpose('حلقة نبضات متكررة لإثبات Online ثم توقف لإثبات Offline');

// جلسات الدعم — M8 (مواصفات البناء §7.6): جلب حالة الجلسة وعرض Scopes المسموحة
// وهوية الموظف داخل النظام، ثم تقرير أحداث ضمن Scopes الجلسة حصراً — أي حدث
// خارج Scopes يرفضه SCC خادمياً (SUPPORT_SCOPE_NOT_ALLOWED).
Artisan::command('scc:support {session_id}', function (string $session_id) use ($scc): void {
    $response = $scc()->supportSession($session_id);

    if (! $response['ok']) {
        $this->error('Support session fetch failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $session = $response['data']['session'];

    $this->table(['field', 'value'], [
        ['id', $session['id']],
        ['status', $session['status']],
        ['agent (FR-SUP-008)', $session['agent']['name'] ?? '-'],
        ['scopes', implode(', ', $session['scopes'] ?: ['-'])],
        ['expires_at', $session['expires_at'] ?? '-'],
        ['remaining_seconds', $session['remaining_seconds'] ?? '-'],
        ['session_token', ! empty($session['session_token']) ? 'present (short-lived)' : '-'],
    ]);
})->purpose('جلب حالة جلسة الدعم وعرض صلاحياتها وهوية الموظف');

Artisan::command('scc:support-event {session_id} {type}', function (string $session_id, string $type) use ($scc): void {
    $response = $scc()->reportSupportEvent($session_id, $type, ['by' => 'demo'], 'demo-'.uniqid());

    if (! $response['ok']) {
        $this->error('Event rejected: '.($response['error']['code'] ?? '?').' — '.($response['error']['message'] ?? ''));

        return;
    }

    $this->info($response['data']['event']['type'].' ['.$response['data']['event']['scope'].'] recorded at '.$response['data']['event']['occurred_at']);
})->purpose('تسجيل حدث دعم ضمن Scopes الجلسة — الأنواع الخارجية ترفض خادمياً');

// التحديثات — M9 (خطة التنفيذ §8-M9؛ مسار E2E-E): عرض التحديثات المتاحة من
// النبضة مع حالة الموافقة والإلزامية، وتقرير بدء/نجاح/فشل التحديث — SCC يرفض
// خادمياً أي بدء دون موافقة عميل معتمدة (UPDATE_NOT_APPROVED — لا تثبيت صامت).
Artisan::command('scc:updates', function () use ($scc): void {
    $response = $scc()->heartbeat(['health' => 'ok']);

    if (! $response['ok']) {
        $this->error('Heartbeat failed: '.($response['error']['code'] ?? '?'));

        return;
    }

    $updates = $response['data']['available_updates'] ?? [];

    if ($updates === []) {
        $this->info('No available updates.');

        return;
    }

    $rows = array_map(fn (array $update): array => [
        $update['release_id'],
        $update['component_name'] ?? '-',
        ($update['current_version'] ?? '-').' → '.$update['target_version'],
        $update['channel'],
        ! empty($update['is_mandatory']) ? 'mandatory' : 'optional',
        $update['approval_status'],
    ], $updates);

    $this->table(['release_id', 'component', 'version', 'channel', 'mandatory', 'approval'], $rows);
})->purpose('عرض التحديثات المتاحة لحالة التثبيت من النبضة الأخيرة');

Artisan::command('scc:report-update {release_id} {component_id} {status} {--error=}', function (string $release_id, string $component_id, string $status, ?string $error) use ($scc): void {
    if (! in_array($status, ['started', 'succeeded', 'failed'], true)) {
        $this->error('status must be started | succeeded | failed');

        return;
    }

    $response = $scc()->reportUpdate($release_id, $component_id, $status, $error);

    if (! $response['ok']) {
        $this->error('Report rejected: '.($response['error']['code'] ?? '?').' — '.($response['error']['message'] ?? ''));

        return;
    }

    $this->info('Update report ['.$response['data']['report']['status'].'] recorded — '
        .$response['data']['previous_version'].' → '.$response['data']['target_version']
        .' at '.$response['data']['reported_at']);
})->purpose('تقرير بدء/نجاح/فشل تحديث — البدء بدون موافقة معتمدة يرفض خادمياً');

/*
|--------------------------------------------------------------------------
| عزل العملاء — M11 (مواصفات البناء §10، خطة التنفيذ §8-M11)
|--------------------------------------------------------------------------
| أوامر إثبات النموذجين: قاعدة مشتركة بـ tenant_id وGlobal Scope إلزامي، وقاعدة
| لكل مستأجر عبر TenantConnectionResolver مع تشغيل Migrations على كل قاعدة
| مستقلة، وJobs وExports واعية بالسياق. بند القبول: «اختبارات عزل القراءة
| والكتابة والتعديل والحذف والعلاقات والمهام الخلفية ناجحة في النموذجين» —
| المصفوفة الكاملة مختبرة آلياً في tests/Isolation على مستوى SCC، وهذه الأوامر
| إثبات حي موثق في RUNBOOK §Demo.
*/

Artisan::command('scc:tenancy:setup', function (): void {
    $resolver = app(TenantConnectionResolver::class);

    // 1) القاعدة المشتركة (الافتراضي) — تهيئة سجل المستأجرين المرجعي.
    Artisan::call('migrate', ['--force' => true]);
    $this->line('Shared connection ['.config('database.default').'] migrated.');

    foreach (['alpha' => 'Alpha Trading LLC', 'beta' => 'Beta Logistics Inc.'] as $key => $name) {
        DemoTenant::query()->updateOrCreate(['key' => $key], ['name' => $name]);
    }

    // 2) نموذج database_per_tenant — إنشاء قاعدة مستقلة وتشغيل Migrations عليها
    //    (مواصفات البناء §10 بند الصريح).
    foreach ((array) config('scc-connector.tenancy.tenant_connections') as $key => $connection) {
        Artisan::call('migrate', ['--database' => $connection, '--force' => true]);
        $this->line("Tenant [$key] migrated on its own connection [$connection].");

        // سجل المستأجرين يبقى مرجعياً — النسخة المحلية داخل قاعدة المستأجر نفسها
        // تثبت أن كل قاعدة مستقلة كاملة (data + schema).
        DemoTenant::on($connection)->updateOrCreate(['key' => $key], ['name' => ['alpha' => 'Alpha Trading LLC', 'beta' => 'Beta Logistics Inc.'][$key] ?? $key]);
    }

    $this->info('Tenancy setup complete — strategy: '.$resolver->defaultStrategy().'.');
})->purpose('تهيئة جداول العزل: القاعدة المشتركة وقواعد المستأجرين المستقلة مع Migrations');

Artisan::command('scc:tenancy:shared', function (): void {
    // نموذج القاعدة المشتركة — كل الاستعلامات على النماذج المحمولة بلا سياق ترفض.
    try {
        DemoItem::count();
        $this->error('UNEXPECTED: query without context was allowed!');

        return;
    } catch (TenantContextRequiredException) {
        $this->line('1) Query without context rejected (TenantContextRequiredException).');
    }

    try {
        DemoItem::query()->create(['name' => 'orphan', 'value' => 0]);
        $this->error('UNEXPECTED: insert without tenant was allowed!');

        return;
    } catch (TenantContextRequiredException) {
        $this->line('2) Insert without tenant rejected (منع الإدخال بدون tenant).');
    }

    // 3) كتابة تحت سياق كل مستأجر — tenant_id يُملأ آلياً، ومحاولة التصريح
    //    بمستأجر آخر ترفض (TenantIsolationViolationException).
    TenantContext::run(['tenant_key' => 'alpha'], function (): void {
        DemoItem::query()->create(['name' => 'alpha-order-1', 'value' => 100]);
        DemoItem::query()->create(['name' => 'alpha-order-2', 'value' => 250]);
    });
    TenantContext::run(['tenant_key' => 'beta'], function (): void {
        DemoItem::query()->create(['name' => 'beta-order-1', 'value' => 999]);
    });
    $this->line('3) Seeded 2 items for alpha and 1 for beta under explicit contexts.');

    try {
        TenantContext::run(['tenant_key' => 'beta'], function (): void {
            // forceFill لمحاكاة التصريح الصريح بـ tenant_id (mass assignment وحده
            // يسقط الحقل) — الحرس يرفض التصريح بمستأجر آخر قبل أي SQL.
            (new DemoItem)->forceFill(['name' => 'spoofed', 'tenant_id' => 'alpha', 'value' => 1])->save();
        });
        $this->error('UNEXPECTED: cross-tenant insert was allowed!');

        return;
    } catch (TenantIsolationViolationException) {
        $this->line('4) Cross-tenant insert rejected (TenantIsolationViolationException).');
    }

    // 4) القراءة والعلاقات المحصورة — كل مستأجر يرى بنوده حصراً.
    $alphaCount = TenantContext::run(['tenant_key' => 'alpha'], fn (): int => DemoItem::count());
    $betaCount = TenantContext::run(['tenant_key' => 'beta'], fn (): int => DemoItem::count());
    $this->line("5) Scoped reads — alpha sees $alphaCount items, beta sees $betaCount item (target: 2 / 1).");

    $alphaRelation = TenantContext::run(['tenant_key' => 'alpha'], fn () => DemoTenant::query()->where('key', 'alpha')->first()?->items()->count());
    $this->line("6) Scoped relation — alpha tenant record exposes $alphaRelation items through hasMany (never beta's).");

    // 5) Job واعٍ بالسياق — الإرسال تحت السياق يلتقط اللقطة في الحمولة المُسلسلة
    //    ذاتها، والاستعادة بعد إلغاء السياق تثبت أنها عبرت حدود النقل.
    $serialized = TenantContext::run(['tenant_key' => 'alpha'], fn (): string => serialize(new ArchiveDemoItems));
    TenantContext::forget();
    $restored = unserialize($serialized);
    $archived = $restored->handle();
    $this->line('7) Context-aware job restored tenant ['.$restored->tenantKey()."] from payload and archived $archived items.");

    $wrongTenantArchives = TenantContext::run(['tenant_key' => 'beta'], fn (): int => DemoItemArchive::count());
    $alphaArchives = TenantContext::run(['tenant_key' => 'alpha'], fn (): int => DemoItemArchive::count());
    $this->line("8) Archives after job — alpha: $alphaArchives, beta: $wrongTenantArchives (target: 2 / 0).");

    // 6) تصدير واعٍ بالسياق — CSV بمحتوى المستأجر حصراً.
    $result = TenantContext::run(['tenant_key' => 'alpha'], fn (): TenantExportResult => (new DemoItemsExport)->run());
    $this->line("9) Export for alpha → {$result->path} ({$result->rowCount} rows, tenant {$result->tenantKey}).");

    $this->info('Shared-database isolation walkthrough complete — see RUNBOOK §Demo.');
})->purpose('إثبات حي لعزل القاعدة المشتركة: قراءة/كتابة/تعديل/علاقات/Job/Export');

Artisan::command('scc:tenancy:per-tenant', function (): void {
    $resolver = app(TenantConnectionResolver::class);

    // 1) Resolver — الاتصال يختلف لكل عميل (بند الموصّفات الصريح).
    $alphaConnection = $resolver->resolveConnectionName('alpha', 'database_per_tenant');
    $betaConnection = $resolver->resolveConnectionName('beta', 'database_per_tenant');
    $this->line("1) Resolver — alpha → [$alphaConnection], beta → [$betaConnection] (distinct per customer).");

    try {
        $resolver->resolveConnectionName('unknown-tenant', 'database_per_tenant');
        $this->error('UNEXPECTED: unknown tenant silently fell back!');

        return;
    } catch (TenantConnectionNotFoundException) {
        $this->line('2) Unknown tenant fails closed (TenantConnectionNotFoundException — no silent fallback).');
    }

    // 2) النموذج المحمول يذهب آلياً لاتصال المستأجر من السياق — كل كتابة تهبط
    //    لقاعدة مستأجرها المستقلة.
    TenantContext::activate('alpha', 'database_per_tenant', $alphaConnection);
    DemoItem::query()->create(['name' => 'alpha-isolated-1', 'value' => 10]);
    DemoItem::query()->create(['name' => 'alpha-isolated-2', 'value' => 20]);
    $alphaModelConnection = (new DemoItem)->getConnectionName();
    $this->line("3) Under alpha context the model connection resolves to [$alphaModelConnection].");
    TenantContext::forget();

    TenantContext::activate('beta', 'database_per_tenant', $betaConnection);
    DemoItem::query()->create(['name' => 'beta-isolated-1', 'value' => 30]);
    TenantContext::forget();

    // 3) إثبات الفصل الفيزيائي — عدّ مباشر على طبقة قاعدة البيانات لكل مستأجر
    //    (قواعد مستقلة كلياً — عدّ خارج النماذج لأنه بروفة الفصل الفيزيائي ذاته).
    $alphaRows = DB::connection($alphaConnection)->table('demo_items')->count();
    $betaRows = DB::connection($betaConnection)->table('demo_items')->count();
    $this->line("4) Physical separation — alpha DB: $alphaRows rows, beta DB: $betaRows rows (target: 2 / 1).");

    // 4) العزل تحت السياق — beta لا ترى ولا تصل ولا تعدّل ولا تحذف بيانات alpha.
    TenantContext::activate('beta', 'database_per_tenant', $betaConnection);
    $visibleToBeta = DemoItem::count();
    $alphaIdInBeta = DemoItem::query()->where('name', 'alpha-isolated-1')->count();
    $deletedThroughBeta = DemoItem::on($betaConnection)->where('name', 'alpha-isolated-2')->delete();
    TenantContext::forget();
    $this->line("5) Beta context sees $visibleToBeta item(s) — its own only; alpha-named rows visible: $alphaIdInBeta; deletes reaching alpha DB: $deletedThroughBeta.");

    $alphaAfter = DB::connection($alphaConnection)->table('demo_items')->count();
    $this->line("6) Alpha DB after beta's delete attempt: $alphaAfter rows (target: 2 — untouched).");

    $this->info('Database-per-tenant isolation walkthrough complete — see RUNBOOK §Demo.');
})->purpose('إثبات حي لنموذج قاعدة لكل مستأجر: Resolver وفصل فيزيائي كامل');

// مجدول اختياري — إن دعمت الاستضافة Cron/Queue (خطة التنفيذ §4.7: Heartbeat انتهازياً
// عند طلبات التطبيق، والجدولة اختيارية إن دعمت البيئة).
Schedule::command('scc:heartbeat')->everyFiveMinutes();
Schedule::command('scc:poll')->everyFiveMinutes();
