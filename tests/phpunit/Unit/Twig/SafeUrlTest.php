<?php

namespace phpunit\Unit\Twig;

use Lle\CruditBundle\Twig\CruditExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The URL field is a link only for http(s) URLs: "javascript:" and the others are displayed as text
 * (the field itself: FieldsTest of the test application).
 */
class SafeUrlTest extends TestCase
{
    #[DataProvider('safeUrlProvider')]
    public function testSafeUrlIsKept(string $value, string $expected): void
    {
        self::assertSame($expected, CruditExtension::safeUrl($value));
    }

    public static function safeUrlProvider(): iterable
    {
        yield 'https' => ['https://www.example.com/a?b=c#d', 'https://www.example.com/a?b=c#d'];
        yield 'http' => ['http://example.com', 'http://example.com'];
        yield 'upper case scheme' => ['HTTPS://example.com/', 'HTTPS://example.com/'];
        yield 'spaces around' => ['  https://example.com  ', 'https://example.com'];
    }

    #[DataProvider('unsafeUrlProvider')]
    public function testUnsafeUrlIsRefused(mixed $value): void
    {
        self::assertNull(CruditExtension::safeUrl($value));
    }

    public static function unsafeUrlProvider(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript mixed case' => ['JaVaScRiPt:alert(1)'];
        yield 'javascript with spaces' => ['  javascript:alert(1)'];
        yield 'javascript with a tab' => ["java\tscript:alert(1)"];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'protocol-relative' => ['//evil.example'];
        yield 'no scheme' => ['www.example.com'];
        yield 'ftp' => ['ftp://example.com/file'];
        yield 'mailto' => ['mailto:a@example.com'];
        yield 'no host' => ['https://'];
        yield 'empty' => [''];
        yield 'null' => [null];
    }
}
