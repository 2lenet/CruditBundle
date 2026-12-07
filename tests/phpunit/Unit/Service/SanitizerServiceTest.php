<?php

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Service\CKEditorSanitizer;
use Lle\CruditBundle\Service\SanitizerService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use phpunit\Unit\Form\Type\CKEditorTypeTest;

class SanitizerServiceTest extends TestCase
{
    /**
     * HTML that runs a script: it is stored by a CKEditor field and displayed with |raw.
     */
    #[DataProvider('xssProvider')]
    public function testScriptIsRemoved(string $dirtyHtml): void
    {
        foreach ([new SanitizerService(), new CKEditorSanitizer()] as $sanitizer) {
            $html = $sanitizer->sanitize($dirtyHtml);

            self::assertStringNotContainsStringIgnoringCase('<script', $html);
            self::assertStringNotContainsStringIgnoringCase('onerror', $html);
            self::assertStringNotContainsStringIgnoringCase('onload', $html);
            self::assertStringNotContainsStringIgnoringCase('javascript:', $html);
            self::assertStringNotContainsStringIgnoringCase('<svg', $html);
        }
    }

    public static function xssProvider(): iterable
    {
        yield 'onerror' => ['<p>text<img src="x" onerror="alert(1)"></p>'];
        yield 'javascript link' => ['<a href="javascript:alert(1)">link</a>'];
        yield 'svg onload' => ['<svg onload="alert(1)"></svg>'];
        yield 'script with src' => ['<script src="//evil.example/x.js"></script>'];
        yield 'rebuilt script' => ['<scr<script>ipt>alert(1)</scr</script>ipt>'];
        yield 'svg data image' => [
            '<img src="data:image/svg+xml;base64,' . base64_encode('<svg onload="alert(1)"></svg>') . '" />',
        ];
        yield 'javascript iframe' => ['<iframe src="javascript:alert(1)"></iframe>'];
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

    /**
     * The Markdown field and |sanitize keep the strict configuration, even after the CKEditor sanitizer ran
     * (HTMLPurifier shares its URI scheme registry across the process).
     */
    public function testStrictConfigurationIsNotChangedByCKEditor(): void
    {
        $link = '<a href="https://example.com" target="_blank">link</a>';
        $image = '<img src="' . CKEditorTypeTest::PNG . '" alt="x" />';
        $iframe = '<iframe src="https://www.youtube.com/embed/abc"></iframe>';

        $ckeditorSanitizer = new CKEditorSanitizer();
        self::assertStringContainsString('target', $ckeditorSanitizer->sanitize($link));
        self::assertStringContainsString('data:', $ckeditorSanitizer->sanitize($image));
        self::assertStringContainsString('<iframe', $ckeditorSanitizer->sanitize($iframe));

        $sanitizer = new SanitizerService();
        self::assertStringNotContainsString('target', $sanitizer->sanitize($link));
        self::assertStringNotContainsString('data:', $sanitizer->sanitize($image));
        self::assertStringNotContainsString('iframe', $sanitizer->sanitize($iframe));
    }

    public function testDefinitionIsCached(): void
    {
        $cacheDir = sys_get_temp_dir() . '/crudit-htmlpurifier-' . uniqid();

        (new CKEditorSanitizer($cacheDir))->sanitize('<p>text</p>');

        self::assertDirectoryExists($cacheDir);
        self::assertNotEmpty(glob($cacheDir . '/*/*.ser'));
        self::assertSame('<p>text</p>', (new CKEditorSanitizer($cacheDir))->sanitize('<p>text</p>'));

        foreach (glob($cacheDir . '/*/*') ?: [] as $file) {
            unlink($file);
        }
        array_map('rmdir', glob($cacheDir . '/*') ?: []);
        rmdir($cacheDir);
    }

    public function testNotWritableCacheDirIsIgnored(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'crudit');

        // a file instead of a directory: the cache cannot be written
        self::assertSame('<p>text</p>', (new SanitizerService($file . '/cache'))->sanitize('<p>text</p>'));

        unlink($file);
    }
}
