<?php

namespace Tests\Unit\Licensing;

use App\Support\Crypto\Ed25519;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * التحقق من تنفيذ Ed25519 بمتجهات RFC 8032 §7 الرسمية
 * (شرط SCC-ADR-018: لا يدّعى نجاح توقيع دون إثبات بمتجهات معتمدة).
 */
final class Ed25519Test extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> */
    public static function rfc8032Vectors(): iterable
    {
        // RFC 8032 §7.1 TEST 1 — SHA(abc)
        yield 'test 1 sha(abc)' => [
            '9d61b19deffd5a60ba844af492ec2cc44449c5697b326919703bac031cae7f60',
            'd75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a',
            '',
            'e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e06522490155',
            '5fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b',
        ];

        // RFC 8032 §7.1 TEST 2 — 0x72
        yield 'test 2' => [
            '4ccd089b28ff96da9db6c346ec114e0f5b8a319f35aba624da8cf6ed4fb8a6fb',
            '3d4017c3e843895a92b70aa74d1b7ebc9c982ccf2ec4968cc0cd55f12af4660c',
            '72',
            '92a009a9f0d4cab8720e820b5f642540a2b27b5416503f8fb3762223ebdb69da',
            '085ac1e43e15996e458f3613d0f11d8c387b2eaeb4302aeeb00d291612bb0c00',
        ];

        // RFC 8032 §7.1 TEST 3 (القيم الرسمية كما وردت في النص المطبوع:
        // السر c5aa...458f7 → العام fc51...8025 — صحّحت نسخة سابقة كانت تحوي hex محرّفًا)
        yield 'test 3' => [
            'c5aa8df43f9f837bedb7442f31dcb7b166d38535076f094b85ce3a2e0b4458f7',
            'fc51cd8e6218a1a38da47ed00230f0580816ed13ba3303ac5deb911548908025',
            'af82',
            '6291d657deec24024827e69c3abe01a30ce548a284743a445e3680d7db5ac3ac',
            '18ff9b538d16f290ae67f760984dc6594a7c15e9716ed28dc027beceea1ec40a',
        ];
    }

    #[DataProvider('rfc8032Vectors')]
    #[Test]
    public function signs_and_verifies_per_rfc_8032_vectors(
        string $secretHex,
        string $publicHex,
        string $messageHex,
        string $sigPart1Hex,
        string $sigPart2Hex,
    ): void {
        $secret = (string) hex2bin($secretHex);
        $message = (string) hex2bin($messageHex);
        $expectedSig = (string) hex2bin($sigPart1Hex.$sigPart2Hex);
        $expectedPublic = Ed25519::publicKey($secret);

        $this->assertSame($publicHex, bin2hex($expectedPublic));
        $this->assertSame(bin2hex($expectedSig), bin2hex(Ed25519::sign($message, $secret)));
        $this->assertTrue(Ed25519::verify($expectedSig, $message, $expectedPublic));
    }

    #[Test]
    public function generated_keypairs_roundtrip(): void
    {
        [$secret, $public] = Ed25519::keypair();

        $this->assertSame(32, strlen($secret));
        $this->assertSame(32, strlen($public));
        $this->assertSame($public, Ed25519::publicKey($secret));

        $sig = Ed25519::sign('رسالة عربية للتوقيع 123', $secret);
        $this->assertTrue(Ed25519::verify($sig, 'رسالة عربية للتوقيع 123', $public));
    }

    #[Test]
    public function tampered_message_and_wrong_key_fail(): void
    {
        [$secret, $public] = Ed25519::keypair();
        [, $otherPublic] = Ed25519::keypair();

        $sig = Ed25519::sign('original', $secret);

        $this->assertFalse(Ed25519::verify($sig, 'tampered', $public));
        $this->assertFalse(Ed25519::verify($sig, 'original', $otherPublic));

        $bytes = unpack('C*', $sig);
        $bytes[1] = $bytes[1] ^ 0x01;
        $this->assertFalse(Ed25519::verify((string) pack('C*', ...$bytes), 'original', $public));
    }

    #[Test]
    public function malformed_inputs_rejected(): void
    {
        [$secret, $public] = Ed25519::keypair();
        $sig = Ed25519::sign('m', $secret);

        $this->assertFalse(Ed25519::verify(substr($sig, 0, 63), 'm', $public));
        $this->assertFalse(Ed25519::verify($sig, 'm', substr($public, 0, 31)));
        // نقطة غير صالحة على المنحنى ترفض بدل الاستثناء
        $this->assertFalse(Ed25519::verify($sig, 'm', str_repeat("\x08", 32)));
    }
}
