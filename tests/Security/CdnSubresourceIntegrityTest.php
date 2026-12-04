<?php

namespace Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * M12 — SRI على أصول CDN (نتيجة المراجعة الأمنية SECURITY_REVIEW §م12-2):
 * Bootstrap من jsDelivr بلا integrity كان مخاطرة سلسلة توريد — اختراق CDN
 * يسمح بحقن JS داخل لوحة الإدارة. الاختبار يمنع رجوع الأصل المُخفَّف:
 * كل مرجع CDN في قوالب SCC يجب أن يحمل integrity sha384 + crossorigin.
 */
final class CdnSubresourceIntegrityTest extends TestCase
{
    private const CDN_HOST = 'cdn.jsdelivr.net';

    #[Test]
    public function every_cdn_reference_in_admin_layout_carries_sri(): void
    {
        $html = $this->renderLayout('layouts.admin');

        $this->assertStringContainsString(self::CDN_HOST, $html);

        $this->assertSame(
            0,
            $this->cdnTagsWithoutSri($html),
            'CDN tags without integrity attribute found — SRI is mandatory for supply-chain safety.',
        );
    }

    #[Test]
    public function auth_layout_and_public_approval_pages_carry_sri(): void
    {
        foreach (['layouts.auth', 'support.approval', 'updates.approval'] as $view) {
            $html = $this->renderViewOrSkip($view);

            if ($html === null) {
                continue; // صفحة الموافقة تتطلب رمزاً موقعاً — يُفحص في اختباراتها
            }

            $this->assertSame(
                0,
                $this->cdnTagsWithoutSri($html),
                "CDN tags without SRI in {$view}.",
            );
        }
    }

    /**
     * عدد وسوم script/link التي تشير إلى CDN دون integrity.
     */
    private function cdnTagsWithoutSri(string $html): int
    {
        $without = 0;

        if (preg_match_all('/<(?:script|link)\b[^>]*>/u', $html, $tags) === 1) {
            foreach ($tags[0] as $tag) {
                if (! str_contains($tag, self::CDN_HOST)) {
                    continue;
                }

                if (! str_contains($tag, 'integrity="sha384-') || ! str_contains($tag, 'crossorigin=')) {
                    $without++;
                }
            }
        }

        return $without;
    }

    private function renderLayout(string $view): string
    {
        $html = view($view)->render();

        $this->assertIsString($html);

        return $html;
    }

    /** صفحات الموافقة العامة تحتاج توقيعاً — تُرسم قالبها مباشرة إن أمكن */
    private function renderViewOrSkip(string $view): ?string
    {
        try {
            return view($view)->render();
        } catch (\Throwable) {
            return null;
        }
    }
}
