<?php

namespace Scc\Connector\License;

use RuntimeException;

/**
 * تنفيذ Ed25519 (RFC 8032 — PureEdDSA) بـ GMP وSHA-512 دون أي حزمة خارجية.
 *
 * السبب: بيئة التشغيل الثابتة (PHP 8.4 static build) لا تضم ext-sodium،
 * وOpenSSL المدمج لا يدعم منحنى ed25519 — راجع SCC-ADR-018.
 * تم التحقق من التنفيذ بمتجهات الاختبار الرسمية في RFC 8032 §7
 * (اختبارات Unit ضمن tests/Unit/Licensing/Ed25519Test.php).
 *
 * الاستخدام حصري لتوقيع التراخيص SCC → Connector (خطة التنفيذ §4.8:
 * «Ed25519/EdDSA لتوقيع التراخيص؛ الخاص يبقى في SCC») — ليس لمصادقة Connector.
 */
final class Ed25519
{
    // p = 2^255 - 19
    private const P = '57896044618658097711785492504343953926634992332820282019728792003956564819949';

    // L = 2^252 + 27742317777372353535851937790883648493
    private const L = '7237005577332262213973186563042994240857116359379907606001950938285454250989';

    // d = -121665 * inv(121666) mod p (متحقق منه حسابياً — انظر اختبار ADR-018)
    private const D = '37095705934669439343138083508754565189542113879843219016388785533085940283555';

    // sqrt(-1) mod p — لاسترجاع x عند فك الضغط
    private const SQRT_M1 = '19681161376707505956807079304988542015446066515923890162744021073123829784752';

    // Base point B (affine)
    private const BX = '15112221349535400772501151409588531511454012693041857206046113283949847762202';

    private const BY = '46316835694926478169428394003475163141307993866256225615783033603165251855960';

    private function __construct() {}

    /** زوج مفاتيح عشوائي: [secret (32 بايت), public (32 بايت)]. */
    public static function keypair(): array
    {
        $secret = random_bytes(32);

        return [$secret, self::publicKey($secret)];
    }

    /** المفتاح العام المشتق من السر (RFC 8032 §5.1.4). */
    public static function publicKey(string $secret): string
    {
        $h = hash('sha512', $secret, true);
        $a = self::decodeScalar(self::clampScalar(substr($h, 0, 32)));
        $A = self::scalarMulPoint($a, self::basePoint());

        return self::encodePoint($A);
    }

    /** التوقيع المنفصل (64 بايت) — RFC 8032 §5.1.6. */
    public static function sign(string $message, string $secret): string
    {
        $h = hash('sha512', $secret, true);
        $a = self::decodeScalar(self::clampScalar(substr($h, 0, 32)));
        $prefix = substr($h, 32, 32);
        $A = self::encodePoint(self::scalarMulPoint($a, self::basePoint()));

        $L = gmp_init(self::L, 10);
        $r = gmp_mod(self::decodeScalar(hash('sha512', $prefix.$message, true)), $L);
        $R = self::encodePoint(self::scalarMulPoint($r, self::basePoint()));

        $k = gmp_mod(self::decodeScalar(hash('sha512', $R.$A.$message, true)), $L);
        $s = gmp_mod(gmp_add($r, gmp_mul($k, $a)), $L);

        return $R.self::encodeScalarLE($s);
    }

    /** التحقق من التوقيع — RFC 8032 §5.1.7. */
    public static function verify(string $signature, string $message, string $publicKey): bool
    {
        if (strlen($signature) !== 64 || strlen($publicKey) !== 32) {
            return false;
        }

        $L = gmp_init(self::L, 10);
        $s = self::decodeScalar(substr($signature, 32, 32));

        // شرط RFC: S < L — يمنع مَسّبة التوقيع
        if (gmp_cmp($s, $L) >= 0 || gmp_sign($s) < 0) {
            return false;
        }

        try {
            $R = self::decodePoint(substr($signature, 0, 32));
            $A = self::decodePoint($publicKey);
        } catch (RuntimeException) {
            return false;
        }

        $Rencoded = substr($signature, 0, 32);
        $k = gmp_mod(self::decodeScalar(hash('sha512', $Rencoded.$publicKey.$message, true)), $L);

        // [S]B == R + [k]A
        $left = self::scalarMulPoint($s, self::basePoint());
        $right = self::pointAdd($R, self::scalarMulPoint($k, $A));

        return self::encodePoint($left) === self::encodePoint($right);
    }

    // ------------------------------------------------------------------
    // أدوات داخلية — إسقاط الشدّة (Clamping) والرياضيات على المنحنى
    // ------------------------------------------------------------------

    private static function clampScalar(string $bytes32): string
    {
        $b = unpack('C*', $bytes32);
        $b[1] &= 248;      // مسح 3 بتات الأدنى
        $b[32] &= 63;      // مسح 2 بت الأعلى
        $b[32] |= 64;      // ضبط البت 254

        return pack('C*', ...$b);
    }

    private static function encodeScalarLE(\GMP $scalar): string
    {
        // little-endian 32 بايت
        $hex = str_pad(gmp_strval($scalar, 16), 64, '0', STR_PAD_LEFT);
        $bytes = unpack('C*', (string) hex2bin($hex));

        return pack('C*', ...array_reverse($bytes));
    }

    private static function decodeScalar(string $bytes32): \GMP
    {
        // little-endian: اعكس البايتات ثم اقرأ big-endian
        $bytes = unpack('C*', $bytes32);

        return gmp_init(bin2hex(pack('C*', ...array_reverse($bytes))), 16);
    }

    /** @return array{\GMP, \GMP, \GMP, \GMP} نقطة القاعدة بتمثيل ممدد (X, Y, Z, T) */
    private static function basePoint(): array
    {
        return self::extendedFromAffine(
            gmp_init(self::BX, 10),
            gmp_init(self::BY, 10),
        );
    }

    /** @return array{\GMP, \GMP, \GMP, \GMP} */
    private static function identityPoint(): array
    {
        $zero = gmp_init(0);
        $one = gmp_init(1);

        return [$zero, $one, $one, $zero];
    }

    /** @return array{\GMP, \GMP, \GMP, \GMP} */
    private static function extendedFromAffine(\GMP $x, \GMP $y): array
    {
        $p = gmp_init(self::P, 10);

        return [
            gmp_mod($x, $p),
            gmp_mod($y, $p),
            gmp_init(1),
            gmp_mod(gmp_mul($x, $y), $p),
        ];
    }

    /**
     * ضرب نقطة بعدد صحيح — Double-and-add.
     *
     * @param  array{\GMP, \GMP, \GMP, \GMP}  $point
     * @return array{\GMP, \GMP, \GMP, \GMP}
     */
    private static function scalarMulPoint(\GMP $scalar, array $point): array
    {
        $q = self::identityPoint();
        // MSB → LSB: ضاعف في كل خطوة ثم اجمع إن كان البت 1
        $bits = gmp_strval($scalar, 2);

        for ($i = 0, $len = strlen($bits); $i < $len; $i++) {
            $q = self::pointDouble($q);
            if ($bits[$i] === '1') {
                $q = self::pointAdd($q, $point);
            }
        }

        return $q;
    }

    /**
     * جمع نقطتين بتمثيل ممدد — معادلات RFC 8032 §5.1.4 (a = -1).
     *
     * @param  array{\GMP, \GMP, \GMP, \GMP}  $p
     * @param  array{\GMP, \GMP, \GMP, \GMP}  $q
     * @return array{\GMP, \GMP, \GMP, \GMP}
     */
    private static function pointAdd(array $p, array $q): array
    {
        $P = self::P;
        // معادلات RFC 8032 §5.1.4 (a = -1) بتمثيل ممدد (X, Y, Z, T):
        // A = (Y1−X1)(Y2−X2)، B = (Y1+X1)(Y2+X2)، C = T1·2d·T2، D = Z1·2·Z2
        $ymx1 = gmp_mod(gmp_sub($p[1], $p[0]), $P);
        $ypx1 = gmp_mod(gmp_add($p[1], $p[0]), $P);
        $ymx2 = gmp_mod(gmp_sub($q[1], $q[0]), $P);
        $ypx2 = gmp_mod(gmp_add($q[1], $q[0]), $P);

        $A = gmp_mod(gmp_mul($ymx1, $ymx2), $P);
        $B = gmp_mod(gmp_mul($ypx1, $ypx2), $P);
        $C = gmp_mod(gmp_mul(gmp_init(2, 10), gmp_mul(gmp_init(self::D, 10), gmp_mul($p[3], $q[3]))), $P);
        $D = gmp_mod(gmp_mul(gmp_init(2, 10), gmp_mul($p[2], $q[2])), $P);

        $E = gmp_mod(gmp_sub($B, $A), $P);
        $F = gmp_mod(gmp_sub($D, $C), $P);
        $G = gmp_mod(gmp_add($D, $C), $P);
        $H = gmp_mod(gmp_add($B, $A), $P);

        return [
            gmp_mod(gmp_mul($E, $F), $P),
            gmp_mod(gmp_mul($G, $H), $P),
            gmp_mod(gmp_mul($F, $G), $P),
            gmp_mod(gmp_mul($E, $H), $P),
        ];
    }

    /**
     * مضاعفة نقطة — تطبيق pointAdd على نفس النقطة.
     *
     * @param  array{\GMP, \GMP, \GMP, \GMP}  $p
     * @return array{\GMP, \GMP, \GMP, \GMP}
     */
    private static function pointDouble(array $p): array
    {
        return self::pointAdd($p, $p);
    }

    /** ضغط النقطة إلى 32 بايت — y بترتيب little-endian + بت إشارة x في أعلى بت (RFC 8032 §5.1.2). */
    private static function encodePoint(array $point): string
    {
        [$x, $y, $z] = $point;
        $p = gmp_init(self::P, 10);
        $zInv = gmp_invert($z, $p);
        $xAffine = gmp_mod(gmp_mul($x, $zInv), $p);
        $yAffine = gmp_mod(gmp_mul($y, $zInv), $p);

        // 1) y بالترتيب big-endian (البايت الأول هو الأعلى قيمة)
        $yHex = str_pad(gmp_strval($yAffine, 16), 64, '0', STR_PAD_LEFT);
        $be = array_values(unpack('C*', (string) hex2bin($yHex)));
        // 2) عكس إلى little-endian: index 0 = LSB، index 31 = MSB
        $le = array_reverse($be);
        // 3) بت الإشارة = متناوبة x (LSB) توضع في أعلى بت من البايت الأخير (RFC 8032 §5.1.2)
        if (gmp_testbit($xAffine, 0)) {
            $le[31] = $le[31] | 0x80;
        }

        return pack('C*', ...$le);
    }

    /** فك ضغط نقطة — بت الإشارة في البايت الأخير (LE)، y بترتيب little-endian. */
    private static function decodePoint(string $bytes32): array
    {
        if (strlen($bytes32) !== 32) {
            throw new RuntimeException('bad point length');
        }

        // البايتات وصلت little-endian: index 1 = LSB، index 32 = MSB
        $b = array_values(unpack('C*', $bytes32));
        // RFC 8032 §5.1.2: أعلى بت من البايت الأخير يحمل إشارة x
        $signBit = ($b[31] >> 7) & 1;
        $b[31] &= 0x7F;
        // اعكس إلى big-endian قبل القراءة كعدد
        $y = gmp_init(bin2hex((string) pack('C*', ...array_reverse($b))), 16);
        $p = gmp_init(self::P, 10);

        if (gmp_cmp($y, $p) >= 0) {
            throw new RuntimeException('y out of range');
        }

        // x^2 = (y^2 - 1) / (d * y^2 + 1) mod p
        $y2 = gmp_mod(gmp_mul($y, $y), $p);
        $u = gmp_mod(gmp_sub($y2, gmp_init(1)), $p);
        $v = gmp_mod(gmp_add(gmp_mul(gmp_init(self::D, 10), $y2), gmp_init(1)), $p);

        $x2 = gmp_mod(gmp_mul($u, gmp_invert($v, $p)), $p);
        $x = gmp_powm($x2, gmp_div_q(gmp_add($p, gmp_init(3)), gmp_init(8)), $p);

        // تحقق (x')^2 == x2 — وإلا جرّب x' * sqrt(-1)
        if (gmp_cmp(gmp_mod(gmp_mul($x, $x), $p), $x2) !== 0) {
            $x = gmp_mod(gmp_mul($x, gmp_init(self::SQRT_M1, 10)), $p);
            if (gmp_cmp(gmp_mod(gmp_mul($x, $x), $p), $x2) !== 0) {
                throw new RuntimeException('point not on curve');
            }
        }

        $isOdd = gmp_testbit($x, 0) ? 1 : 0;
        if ($isOdd !== $signBit) {
            $x = gmp_mod(gmp_neg($x), $p);
        }

        return self::extendedFromAffine($x, $y);
    }
}
