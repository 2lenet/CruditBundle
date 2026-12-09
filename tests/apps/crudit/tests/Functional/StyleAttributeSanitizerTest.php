<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Lle\CruditBundle\Service\SanitizerService;
use Lle\CruditBundle\Service\StyleAttributeSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `style` of the rich text editor: colours, size and alignment as it writes them, nothing else (no `url()`, no
 * `expression()`, no position, no name of colour).
 */
class StyleAttributeSanitizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function spans(): iterable
    {
        yield 'colour' => ['<span style="color:#dc2626">a</span>', '<span style="color:#dc2626">a</span>'];
        yield 'short hex and upper case' => ['<span style="color: #ABC">a</span>', '<span style="color:#aabbcc">a</span>'];
        yield 'rgb() of the browser' => ['<span style="color: rgb(220, 38, 38);">a</span>', '<span style="color:#dc2626">a</span>'];
        yield 'rgba opaque' => ['<span style="color: rgba(220, 38, 38, 1)">a</span>', '<span style="color:#dc2626">a</span>'];
        yield 'all three, in the order of the editor' => ['<span style="font-size: 1.25em; background-color: #fef08a; color: #000">a</span>', '<span style="color:#000000;background-color:#fef08a;font-size:1.25em">a</span>'];
        yield 'important is dropped' => ['<span style="color: #dc2626 !important">a</span>', '<span style="color:#dc2626">a</span>'];
        yield 'a block has a text-align' => ['<p style="text-align: center">a</p>', '<p style="text-align:center">a</p>'];
        yield 'an item, a heading' => ['<ul><li style="text-align:right">a</li></ul><h3 style="text-align:justify">b</h3>', '<ul><li style="text-align:right">a</li></ul><h3 style="text-align:justify">b</h3>'];
    }

    #[DataProvider('spans')]
    public function testWhatTheEditorWritesIsKept(string $html, string $expected): void
    {
        self::assertSame($expected, (new SanitizerService())->sanitize($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dropped(): iterable
    {
        yield 'a name of colour' => ['<span style="color:red">a</span>', '<span>a</span>'];
        yield 'a function' => ['<span style="background-color: url(https://example.org/x.png)">a</span>', '<span>a</span>'];
        yield 'expression()' => ['<span style="color: expression(alert(1))">a</span>', '<span>a</span>'];
        yield 'a colour out of range' => ['<span style="color: rgb(300, 0, 0)">a</span>', '<span>a</span>'];
        yield 'a transparent colour' => ['<span style="color: rgba(0, 0, 0, 0.5)">a</span>', '<span>a</span>'];
        yield 'a size that is not one of the editor' => ['<span style="font-size: 40px">a</span>', '<span>a</span>'];
        yield 'what is not colour nor size' => ['<span style="position: fixed; inset: 0; color: #dc2626">a</span>', '<span style="color:#dc2626">a</span>'];
        yield 'a text-align on a span' => ['<span style="text-align:center">a</span>', '<span>a</span>'];
        yield 'a colour on a block' => ['<p style="color:#dc2626">a</p>', '<p>a</p>'];
        yield 'an alignment of the language' => ['<p style="text-align:start">a</p>', '<p>a</p>'];
        yield 'a style on a link' => ['<a href="https://example.org" style="color:#dc2626">a</a>', '<a href="https://example.org" rel="noopener noreferrer">a</a>'];
        yield 'a class' => ['<span class="x" style="color:#dc2626">a</span>', '<span style="color:#dc2626">a</span>'];
    }

    #[DataProvider('dropped')]
    public function testWhatTheEditorDoesNotWriteIsDropped(string $html, string $expected): void
    {
        self::assertSame($expected, (new SanitizerService())->sanitize($html));
    }

    public function testTheUnderlineIsAnElement(): void
    {
        self::assertSame('<p><u>a</u></p>', (new SanitizerService())->sanitize('<p><u>a</u></p>'));
    }

    public function testColour(): void
    {
        self::assertSame('#112233', StyleAttributeSanitizer::colour('#123'));
        self::assertNull(StyleAttributeSanitizer::colour('#12345'));
        self::assertNull(StyleAttributeSanitizer::colour('var(--x)'));
    }
}
