<?php

namespace Tests\Unit;

use App\Modules\IAM\Services\Base32;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Base32Test extends TestCase
{
    public static function rfc4648Vectors(): array
    {
        return [
            ['', ''],
            ['f', 'MY'],
            ['fo', 'MZXQ'],
            ['foo', 'MZXW6'],
            ['foob', 'MZXW6YQ'],
            ['fooba', 'MZXW6YTB'],
            ['foobar', 'MZXW6YTBOI'],
        ];
    }

    #[Test]
    #[DataProvider('rfc4648Vectors')]
    public function encodes_rfc4648_vectors(string $plain, string $expected): void
    {
        $this->assertSame($expected, Base32::encode($plain));
    }

    #[Test]
    #[DataProvider('rfc4648Vectors')]
    public function decodes_rfc4648_vectors(string $plain, string $encoded): void
    {
        $this->assertSame($plain, Base32::decode($encoded));
    }

    #[Test]
    public function decode_ignores_separators_and_case(): void
    {
        $this->assertSame('foobar', Base32::decode('mzxw6-ytboi'));
    }

    #[Test]
    public function random_bytes_roundtrip(): void
    {
        for ($i = 1; $i <= 64; $i++) {
            $bytes = random_bytes($i);

            $this->assertSame($bytes, Base32::decode(Base32::encode($bytes)));
        }
    }

    #[Test]
    public function decode_rejects_invalid_characters(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Base32::decode('ABC1');
    }
}
