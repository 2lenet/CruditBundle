<?php

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Service\SanitizerService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SanitizerServiceTest extends TestCase
{
    /**
     * HTML that runs a script: it is stored by a CKEditor field and displayed with |raw.
     */
    #[DataProvider('xssProvider')]
    public function testScriptIsRemoved(string $dirtyHtml): void
    {
        $html = (new SanitizerService())->sanitize($dirtyHtml);

        self::assertStringNotContainsStringIgnoringCase('<script', $html);
        self::assertStringNotContainsStringIgnoringCase('onerror', $html);
        self::assertStringNotContainsStringIgnoringCase('onload', $html);
        self::assertStringNotContainsStringIgnoringCase('javascript:', $html);
        self::assertStringNotContainsStringIgnoringCase('<svg', $html);
    }

    public static function xssProvider(): iterable
    {
        yield 'onerror' => ['<p>text<img src="x" onerror="alert(1)"></p>'];
        yield 'javascript link' => ['<a href="javascript:alert(1)">link</a>'];
        yield 'svg onload' => ['<svg onload="alert(1)"></svg>'];
        yield 'script with src' => ['<script src="//evil.example/x.js"></script>'];
        yield 'rebuilt script' => ['<scr<script>ipt>alert(1)</scr</script>ipt>'];
    }

    #[DataProvider('formattingProvider')]
    public function testFormattingIsKept(string $html): void
    {
        self::assertSame($html, (new SanitizerService())->sanitize($html));
    }

    public static function formattingProvider(): iterable
    {
        yield 'paragraph' => ['<p><strong>bold</strong> and <em>italic</em></p>'];
        yield 'link' => ['<p><a href="https://example.com">link</a></p>'];
        yield 'list' => ['<ul><li>one</li><li>two</li></ul>'];
    }

    public function testEmptyValues(): void
    {
        $sanitizer = new SanitizerService();

        self::assertSame('0', $sanitizer->sanitize('0'));
        self::assertSame('', $sanitizer->sanitize(''));
        self::assertSame('', $sanitizer->sanitize(null));
    }
}
