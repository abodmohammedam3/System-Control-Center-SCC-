<?php

namespace Scc\Connector\Tenancy;

/**
 * نتيجة تصدير واعٍ بالسياق — المضيف يوثق بها (tenant_key والاتصال والمسار وعدد
 * الصفوف) دون أي بيانات حساسة في السجل — قاعدة §0.1-9/10.
 */
final class TenantExportResult
{
    public function __construct(
        public readonly string $tenantKey,
        public readonly string $strategy,
        public readonly ?string $connection,
        public readonly string $path,
        public readonly int $rowCount,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'tenant_key' => $this->tenantKey,
            'strategy' => $this->strategy,
            'connection' => $this->connection,
            'path' => $this->path,
            'row_count' => $this->rowCount,
        ];
    }
}
