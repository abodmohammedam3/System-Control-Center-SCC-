<?php

namespace App\Modules\Releases\Services;

/**
 * مقارنة الإصدارات الدلالية (Semver) — M9 (خطة التنفيذ §4.13):
 * عرض «التحديثات المتاحة» يقارن إصدار الإصدار المرشح بإصدار عملية النشر الحالية.
 * الصيغة المدعومة: MAJOR.MINOR.PATCH مع لاحقة إصدار تمهيدي اختيارية
 * (‎-rc.1، -beta.2 وفق قواعد semver.org المبسطة). أي نص غير قابل للتحليل
 * يعيد null — المتصل يقرر السياسة (ADR-024: الإصدار غير القابل للتحليل
 * لا يُعرض أبداً كمتاح؛ الإصدار الحالي غير المعروف يعرض أحدث released حصراً).
 */
final class Semver
{
    /**
     * تحليل نص إصدار إلى أرقامه — null إن لم يطابق الصيغة الدلالية.
     *
     * @return array{major: int, minor: int, patch: int, pre: string}|null
     */
    public static function parse(string $version): ?array
    {
        $trimmed = trim($version);

        if ($trimmed === '' || mb_strlen($trimmed) > 50) {
            return null;
        }

        if (preg_match('/^([0-9]+\.[0-9]+\.[0-9]+)(?:-([0-9A-Za-z][0-9A-Za-z.\-]*))?$/', $trimmed, $matches) !== 1) {
            return null;
        }

        [$major, $minor, $patch] = array_map(intval(...), explode('.', $matches[1]));

        return [
            'major' => $major,
            'minor' => $minor,
            'patch' => $patch,
            'pre' => $matches[2] ?? '',
        ];
    }

    /**
     * مقارنة إصدارين قابلين للتحليل — 1 إذا a أكبر، -1 إذا أصغر، 0 للتساوي،
     * null إذا أي منهما غير قابل للتحليل.
     */
    public static function compare(string $a, string $b): ?int
    {
        $left = self::parse($a);
        $right = self::parse($b);

        if ($left === null || $right === null) {
            return null;
        }

        foreach (['major', 'minor', 'patch'] as $part) {
            if ($left[$part] !== $right[$part]) {
                return $left[$part] > $right[$part] ? 1 : -1;
            }
        }

        // semver: الإصدار التمهيدي أقل من الإصدار الرسمي (1.0.0-rc.1 < 1.0.0)
        if ($left['pre'] === $right['pre']) {
            return 0;
        }

        if ($left['pre'] === '') {
            return 1;
        }

        if ($right['pre'] === '') {
            return -1;
        }

        // مقارنة المعرفات التمهيدية وفق semver.org §11: كل معرف يقارن منفرداً —
        // الرقمية مقارنة رقمية (beta.2 < beta.10)، والرقمية أقل من غير الرقمية،
        // وغير الرقمية مقارنة معجمية ASCII.
        $leftParts = explode('.', $left['pre']);
        $rightParts = explode('.', $right['pre']);

        $length = max(count($leftParts), count($rightParts));

        for ($index = 0; $index < $length; $index++) {
            $a = $leftParts[$index] ?? null;
            $b = $rightParts[$index] ?? null;

            if ($a === $b) {
                continue;
            }

            // مجموعة أقصر تسبق الأطول (1.0.0-alpha < 1.0.0-alpha.1)
            if ($a === null) {
                return -1;
            }

            if ($b === null) {
                return 1;
            }

            $aNumeric = ctype_digit($a);
            $bNumeric = ctype_digit($b);

            if ($aNumeric && $bNumeric) {
                return (int) $a <=> (int) $b;
            }

            if ($aNumeric !== $bNumeric) {
                return $aNumeric ? -1 : 1;
            }

            return strcmp($a, $b) > 0 ? 1 : -1;
        }

        return 0;
    }

    /** هل $candidate أحدث من $current؟ — null إذا أي منهما غير قابل للتحليل. */
    public static function isNewer(string $candidate, string $current): ?bool
    {
        $comparison = self::compare($candidate, $current);

        return $comparison === null ? null : $comparison > 0;
    }
}
