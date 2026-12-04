<?php

namespace Scc\Connector\Tenancy;

use Illuminate\Support\Facades\Log;

/**
 * سياق المستأجر الصريح — أساس عزل العملاء في التطبيق المستهدف (مواصفات البناء §10
 * «المتطلبات المشتركة»: «لا يُنفَّذ أي استعلام بدون سياق عميل محدد في Demo App؛
 * Queue Jobs تحمل سياق العميل صراحة؛ وتوثَّق الاستراتيجية في إعدادات كل تثبيت»).
 *
 * المبادئ:
 * - السياق قيمة صريحة (tenant key + استراتيجية + اسم اتصال) لا تُستنتج — كل استعلام
 *   على Model يحمل BelongsToTenant يُلزم بسياق نشط وإلا رُفض بالاستثناء.
 * - `snapshot()`/`restore()` يحملان السياق عبر حدود التسلسل (طوابير Queue، Exports)
 *   — النقل يحمل السياق في الحمولة ذاتها لا من الإعدادات العامة.
 * - `run()` يعيد الحالة السابقة بعد الاستدعاء (تداخل آمن)، و`runUnscoped()` باب
 *   هروب صريح وحيد للعمليات الإدارية الموثقة في التطبيق المضيف — كل تجاوز يُسجل
 *   في سجل التطبيق (Log warning) ولا يمر بلا أثر.
 * - SCC ذاته لا يستخدم هذا النظام — بياناته إدارية (مواصفات البناء §10: «أما SCC
 *   نفسه فتبقى بياناته إدارية»).
 */
final class TenantContext
{
    /** استراتيجية قاعدة مشتركة — tenant_id على الجداول ذاتها. */
    public const STRATEGY_SHARED_DATABASE = 'shared_database';

    /** استراتيجية قاعدة لكل مستأجر — اتصال مستقل يحدده TenantConnectionResolver. */
    public const STRATEGY_DATABASE_PER_TENANT = 'database_per_tenant';

    /** الاستراتيجيات المغلقة المسموحة — أي قيمة أخرى ترفض (لا قيمة عشوائية). */
    public const STRATEGIES = [
        self::STRATEGY_SHARED_DATABASE,
        self::STRATEGY_DATABASE_PER_TENANT,
    ];

    /** @var array{tenant_key: string, strategy: string, connection: ?string, label: ?string}|null */
    private static ?array $current = null;

    /** عمق باب الهروب الصريح — يُحسب مرجعياً حتى يعمل داخل الاستدعاءات المتداخلة. */
    private static int $bypassDepth = 0;

    /**
     * تفعيل السياق — يُستدعى من التطبيق المضيف بعد حل الاتصال (Resolver) أو مباشرة
     * في النموذج المشترك. الاستراتيجية مغلقة الصيغة، والاتصال يُحمل كما هو.
     */
    public static function activate(
        string $tenantKey,
        string $strategy = self::STRATEGY_SHARED_DATABASE,
        ?string $connection = null,
        ?string $label = null,
    ): void {
        if ($tenantKey === '') {
            throw new \InvalidArgumentException('Tenant key must be a non-empty string.');
        }

        if (! in_array($strategy, self::STRATEGIES, true)) {
            throw new \InvalidArgumentException(
                "Unknown tenant strategy [{$strategy}] — allowed: ".implode(', ', self::STRATEGIES).'.'
            );
        }

        self::$current = [
            'tenant_key' => $tenantKey,
            'strategy' => $strategy,
            'connection' => $connection,
            'label' => $label,
        ];
    }

    /** هل هناك سياق نشط؟ */
    public static function active(): bool
    {
        return self::$current !== null;
    }

    /** مفتاح المستأجر الحالي — يرمي استثناء إن لم يوجد سياق (لا صمت). */
    public static function requireTenantKey(): string
    {
        $key = self::tenantKey();

        if ($key === null) {
            throw new TenantContextRequiredException(
                'No active tenant context — set one with TenantContext::activate() before tenant-scoped work.'
            );
        }

        return $key;
    }

    public static function tenantKey(): ?string
    {
        return self::$current['tenant_key'] ?? null;
    }

    public static function strategy(): ?string
    {
        return self::$current['strategy'] ?? null;
    }

    /** اسم الاتصال المحمول في السياق (null = اتصال الـ Model الافتراضي — نموذج مشترك). */
    public static function connection(): ?string
    {
        return self::$current['connection'] ?? null;
    }

    public static function label(): ?string
    {
        return self::$current['label'] ?? null;
    }

    /** إلغاء السياق — بعد العمل أو بين الاختبارات. */
    public static function forget(): void
    {
        self::$current = null;
    }

    /**
     * تنفيذ استدعاء تحت سياق محدد ثم إعادة الحالة السابقة — التداخل آمن، والفشل
     * يُعيد الحالة عبر finally.
     *
     * @param  array{tenant_key: string, strategy?: string, connection?: ?string, label?: ?string}  $context
     */
    public static function run(array $context, callable $callback): mixed
    {
        $previous = self::$current;

        self::activate(
            $context['tenant_key'],
            $context['strategy'] ?? self::STRATEGY_SHARED_DATABASE,
            $context['connection'] ?? null,
            $context['label'] ?? null,
        );

        try {
            return $callback();
        } finally {
            self::$current = $previous;
        }
    }

    /**
     * لقطة السياق للنقل عبر حدود التسلسل (Jobs/Exports) — قيم صريحة فقط.
     *
     * @return array{tenant_key: string, strategy: string, connection: ?string, label: ?string}|null
     */
    public static function snapshot(): ?array
    {
        return self::$current;
    }

    /** إرجاع سياق من لقطة — لقطة غير صالحة ترفض ولا تُبنى كسياق صامت. */
    public static function restore(?array $snapshot): void
    {
        if ($snapshot === null) {
            self::forget();

            return;
        }

        self::activate(
            (string) $snapshot['tenant_key'],
            (string) ($snapshot['strategy'] ?? self::STRATEGY_SHARED_DATABASE),
            isset($snapshot['connection']) ? (string) $snapshot['connection'] : null,
            isset($snapshot['label']) ? (string) $snapshot['label'] : null,
        );
    }

    /**
     * باب الهروب الصريح الوحيد من النطاق الإلزامي — للعمليات الإدارية الموثقة في
     * التطبيق المضيف فقط (مواصفات البناء §10: «لا يمكن تجاوزه إلا بصلاحية صريحة
     * مسجلة في Audit» — التسجيل الفعلي في Audit مسؤولية التطبيق المضيف؛ الحزمة
     * تسجل كل تجاوز في Log warning حتى لا يمر بلا أثر). بعد الاستدعاء يعود
     * الإلزام حصراً.
     */
    public static function runUnscoped(callable $callback): mixed
    {
        self::$bypassDepth++;

        try {
            if (self::$bypassDepth === 1) {
                Log::warning('scc-connector.tenant_scope_bypassed', [
                    'tenant_key' => self::$current['tenant_key'] ?? null,
                    'reason' => 'explicit runUnscoped() call — must be audited by the host application',
                ]);
            }

            return $callback();
        } finally {
            self::$bypassDepth = max(0, self::$bypassDepth - 1);
        }
    }

    /** هل النطاق الإلزامي متجاوز حالياً (داخل runUnscoped)؟ */
    public static function unscoped(): bool
    {
        return self::$bypassDepth > 0;
    }
}
