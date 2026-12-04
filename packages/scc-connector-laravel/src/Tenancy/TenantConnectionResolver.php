<?php

namespace Scc\Connector\Tenancy;

/**
 * محلل اتصال المستأجر — مواصفات البناء §10 (Database per Tenant): «وجود آلية
 * اختيار اتصال حسب التثبيت (Tenant Connection Resolver)، وإنشاء قاعدة مستقلة
 * وتشغيل Migrations عليها في تطبيق Demo، مع اختبار يثبت اختلاف الاتصال لكل عميل».
 *
 * المبادئ:
 * - الاستراتيجية تُقرأ من إعدادات التثبيت في التطبيق المضيف (installations
 *   .db_strategy بيان وصفي في SCC — SCC لا يستعلم من قواعد العملاء إطلاقاً).
 * - النموذج المشترك → اسم الاتصال المشترك (null = اتصال Laravel الافتراضي).
 * - قاعدة لكل مستأجر → خريطة tenant_key → اسم اتصال معرّف في التطبيق المضيف؛
 *   مفتاح غير معيّن يرفض فوراً (TenantConnectionNotFoundException) — لا سقوط
 *   صامت على الاتصال المشترك، فالاتصال الخاطئ أشد من رفض الطلب.
 */
final class TenantConnectionResolver
{
    /**
     * @param  array{strategy?: string, shared_connection?: ?string, tenant_connections?: array<string, string>}  $config
     */
    public function __construct(
        private readonly array $config = [],
    ) {}

    /** بناء من إعدادات الحزمة config('scc-connector.tenancy'). */
    public static function fromArray(array $config): self
    {
        return new self($config);
    }

    /**
     * اسم الاتصال للمستأجر — الاستراتيجية الممررة تسبق الافتراضي من الإعدادات،
     * والقيمة غير المغلقة ترفض (لا استراتيجيات عشوائية).
     */
    public function resolveConnectionName(string $tenantKey, ?string $strategy = null): string
    {
        $effective = $strategy ?? $this->defaultStrategy();

        if (! in_array($effective, TenantContext::STRATEGIES, true)) {
            throw new \InvalidArgumentException(
                "Unknown tenant strategy [{$effective}] — allowed: ".implode(', ', TenantContext::STRATEGIES).'.'
            );
        }

        if ($effective === TenantContext::STRATEGY_SHARED_DATABASE) {
            return (string) ($this->config['shared_connection'] ?? '');
        }

        $connections = (array) ($this->config['tenant_connections'] ?? []);

        if (! array_key_exists($tenantKey, $connections) || ! is_string($connections[$tenantKey]) || $connections[$tenantKey] === '') {
            throw new TenantConnectionNotFoundException(sprintf(
                'No database connection mapped for tenant [%s] (strategy: database_per_tenant) — '
                .'register it in scc-connector.tenancy.tenant_connections; failing closed, no silent fallback.',
                $tenantKey,
            ));
        }

        return $connections[$tenantKey];
    }

    /**
     * تفعيل السياق الكامل للمستأجر (حل الاتصال ثم activate) — المسار المعياري في
     * التطبيق المضيف قبل أي عمل على النماذج المحمولة.
     */
    public function activateFor(string $tenantKey, ?string $strategy = null): void
    {
        $effective = $strategy ?? $this->defaultStrategy();
        $connection = $this->resolveConnectionName($tenantKey, $effective);

        TenantContext::activate(
            $tenantKey,
            $effective,
            $connection !== '' ? $connection : null,
        );
    }

    /** الاستراتيجية الافتراضية من الإعدادات — البيان الوصفي لاستراتيجية التثبيت. */
    public function defaultStrategy(): string
    {
        $strategy = (string) ($this->config['strategy'] ?? TenantContext::STRATEGY_SHARED_DATABASE);

        if (! in_array($strategy, TenantContext::STRATEGIES, true)) {
            throw new \InvalidArgumentException(
                "Unknown default tenant strategy [{$strategy}] — allowed: ".implode(', ', TenantContext::STRATEGIES).'.'
            );
        }

        return $strategy;
    }
}
