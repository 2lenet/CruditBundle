<?php

declare(strict_types=1);

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Service\SanitizerService;
use PHPUnit\Framework\TestCase;

/**
 * `lle_crudit.sanitizer.extra_elements` adds to what the bundle allows on an element, it does not replace it.
 */
class SanitizerServiceTest extends TestCase
{
    public function testAnAttributeAddedToALinkKeepsItsHref(): void
    {
        $sanitizer = new SanitizerService(['a' => ['title']]);

        self::assertSame(
            '<p><a href="/page" title="t" rel="noopener noreferrer">x</a></p>',
            $sanitizer->sanitize('<p><a href="/page" title="t" onclick="x()">x</a></p>'),
        );
    }

    public function testAnAttributeAddedToASpanOrAParagraphKeepsTheStyle(): void
    {
        $sanitizer = new SanitizerService(['span' => ['class'], 'p' => ['class']]);

        self::assertSame(
            '<p class="a" style="text-align:center"><span class="b" style="color:#ff0000">x</span></p>',
            $sanitizer->sanitize('<p class="a" style="text-align:center"><span class="b" style="color:#ff0000">x</span></p>'),
        );
    }

    public function testANewElementIsAllowedWithItsAttributes(): void
    {
        $sanitizer = new SanitizerService(['table' => [], 'tbody' => [], 'tr' => [], 'td' => ['colspan']]);
        $html = $sanitizer->sanitize('<table><tbody><tr><td colspan="2" class="c">x</td></tr></tbody></table>');

        self::assertStringContainsString('<td colspan="2">x</td>', $html);
        self::assertStringNotContainsString('class', $html);
    }

    public function testWithoutExtraElementsATableIsDropped(): void
    {
        self::assertStringNotContainsString('<table', (new SanitizerService())->sanitize('<table><tr><td>x</td></tr></table>'));
    }
}
