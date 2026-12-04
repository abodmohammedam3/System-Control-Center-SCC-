<?php

namespace Tests\Unit\Releases;

use App\Modules\Releases\Services\Semver;
use PHPUnit\Framework\TestCase;

/**
 * مقارنة الإصدارات الدلالية — M9 (خطة التنفيذ §4.13؛ قرار SCC-ADR-024):
 * أساس قرار «التحديث المتاح» — الأحدث فقط يعرض، وغير القابل للتحليل لا يعرض.
 */
final class SemverTest extends TestCase
{
    public function test_parses_plain_semver(): void
    {
        $parsed = Semver::parse('1.2.3');

        $this->assertNotNull($parsed);
        $this->assertSame(1, $parsed['major']);
        $this->assertSame(2, $parsed['minor']);
        $this->assertSame(3, $parsed['patch']);
        $this->assertSame('', $parsed['pre']);
    }

    public function test_parses_pre_release_suffix(): void
    {
        $parsed = Semver::parse('2.0.0-rc.1');

        $this->assertNotNull($parsed);
        $this->assertSame(2, $parsed['major']);
        $this->assertSame('rc.1', $parsed['pre']);
    }

    public function test_rejects_non_semver_strings(): void
    {
        foreach (['', '  ', '1.2', 'v1.2.3', '1.2.3.4', 'abc', '١.٢.٣', '1.2.x'] as $invalid) {
            $this->assertNull(Semver::parse($invalid), "يجب رفض: $invalid");
        }
    }

    public function test_compares_versions_across_parts(): void
    {
        $this->assertSame(1, Semver::compare('2.0.0', '1.9.9'));
        $this->assertSame(1, Semver::compare('1.10.0', '1.9.0'));
        $this->assertSame(1, Semver::compare('1.0.1', '1.0.0'));
        $this->assertSame(-1, Semver::compare('0.9.9', '1.0.0'));
        $this->assertSame(0, Semver::compare('3.4.5', '3.4.5'));
    }

    public function test_pre_release_is_lower_than_release(): void
    {
        $this->assertSame(-1, Semver::compare('1.0.0-rc.1', '1.0.0'));
        $this->assertSame(1, Semver::compare('1.0.0', '1.0.0-rc.1'));
        $this->assertSame(-1, Semver::compare('1.0.0-beta.2', '1.0.0-beta.10'));
    }

    public function test_compare_returns_null_for_unparseable_input(): void
    {
        $this->assertNull(Semver::compare('1.2.3', 'not-a-version'));
        $this->assertNull(Semver::compare('also-bad', '1.2.3'));
    }

    public function test_is_newer_answers_directly(): void
    {
        $this->assertTrue(Semver::isNewer('1.1.0', '1.0.0'));
        $this->assertFalse(Semver::isNewer('1.0.0', '1.1.0'));
        $this->assertFalse(Semver::isNewer('1.0.0', '1.0.0'));
        $this->assertTrue(Semver::isNewer('1.0.0', '1.0.0-rc.1'));
        $this->assertNull(Semver::isNewer('bad', '1.0.0'));
    }
}
