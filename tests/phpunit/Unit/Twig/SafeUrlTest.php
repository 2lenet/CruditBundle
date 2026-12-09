<?php

namespace phpunit\Unit\Twig;

use Lle\CruditBundle\Twig\CruditExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The URL field is a link only for http(s) URLs: "javascript:" and the others are displayed as text.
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

    public function testUnsafeValueIsRenderedAsText(): void
    {
        $html = $this->render('javascript:alert(1)');

        self::assertStringNotContainsString('href', $html);
        self::assertStringContainsString('javascript:alert(1)', $html);
    }

    public function testTextValueIsEscaped(): void
    {
        $html = $this->render('javascript:"<img src=x onerror=alert(1)>');

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img', $html);
    }

    public function testLinkValueIsEscapedInHref(): void
    {
        $html = $this->render('https://example.com"onmouseover=alert(1)');

        self::assertStringContainsString('href="https://example.com&quot;onmouseover=alert(1)"', $html);
        self::assertStringNotContainsString('"onmouseover', $html);
    }

    public function testSafeValueIsALinkWithRel(): void
    {
        $html = $this->render('https://example.com');

        self::assertStringContainsString(
            '<a href="https://example.com" target="_blank" rel="noopener noreferrer">https://example.com</a>',
            $html
        );
        self::assertSame(1, substr_count($html, '<a '));
    }

    public function testUnsafeValueIsRenderedAsTextInEditInPlace(): void
    {
        $html = $this->render('javascript:alert(1)', editInPlace: true);

        self::assertStringNotContainsString('href', $html);
        self::assertStringContainsString('crudit-eip-value', $html);
    }

    public function testSafeValueIsOneLinkInEditInPlace(): void
    {
        $html = $this->render('https://example.com', editInPlace: true);

        self::assertSame(1, substr_count($html, '<a '));
    }

    private function render(string $value, bool $editInPlace = false): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../../src/Resources/views', 'LleCrudit');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter($this->extensionFilter('crudit_safe_url'));
        $twig->addFunction(new TwigFunction('path', fn(string $route, array $params = []) => '/order/editdata/1'));
        $twig->addFunction(new TwigFunction('is_granted', fn() => true));

        return $twig->render('@LleCrudit/field/url.html.twig', [
            'value' => $value,
            'resource' => (object)['id' => 1],
            'view' => [
                'field' => [
                    'editInPlace' => $editInPlace,
                    'id' => 'url',
                    'options' => ['edit_route' => 'app_crudit_order_editdata'],
                ],
            ],
        ]);
    }

    /**
     * The filter as CruditExtension declares it, so that a renamed filter fails here too. The extension is created
     * without its constructor: the filter is a static method and needs none of its services.
     */
    private function extensionFilter(string $name): TwigFilter
    {
        $extension = (new \ReflectionClass(CruditExtension::class))->newInstanceWithoutConstructor();
        foreach ($extension->getFilters() as $filter) {
            if ($filter->getName() === $name) {
                return $filter;
            }
        }

        self::fail(sprintf('CruditExtension does not declare the "%s" filter.', $name));
    }
}
