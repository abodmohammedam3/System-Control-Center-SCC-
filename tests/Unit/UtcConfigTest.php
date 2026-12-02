<?php

namespace Tests\Unit;

use Tests\TestCase;

class UtcConfigTest extends TestCase
{
    /**
     * قاعدة 0.1-13 من خطة التنفيذ: الأوقات تُخزن UTC دائمًا.
     * هذا الاختبار يثبت أن إعدادات التطبيق الأساسية ملتزمة بها منذ M0.
     */
    public function test_application_timezone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
    }
}
