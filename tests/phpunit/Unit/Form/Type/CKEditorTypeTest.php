<?php

namespace phpunit\Unit\Form\Type;

use Lle\CruditBundle\Form\Type\CKEditorType;
use Lle\CruditBundle\Service\CKEditorSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CKEditorTypeTest extends TypeTestCase
{
    public const PNG = 'data:image/png;base64,'
        . 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function testSubmittedHtmlIsSanitized(): void
    {
        $form = $this->createForm();
        $form->submit('<p>text<img src="x" onerror="alert(1)"><a href="javascript:alert(1)">link</a></p>');

        self::assertIsString($form->getData());
        self::assertStringContainsString('<p>text', $form->getData());
        self::assertStringNotContainsString('onerror', $form->getData());
        self::assertStringNotContainsString('javascript:', $form->getData());
    }

    /**
     * Usual CKEditor content.
     */
    #[DataProvider('formattingProvider')]
    public function testFormattingIsKept(string $html): void
    {
        $form = $this->createForm();
        $form->submit($html);

        self::assertSame($html, $form->getData());
    }

    public static function formattingProvider(): iterable
    {
        yield 'alignment' => ['<p style="text-align:center;">centered</p>'];
        yield 'anchor' => ['<h2 id="part-1">Part 1</h2><p><a href="#part-1">go</a></p>'];
        yield 'pasted image' => ['<p><img src="' . self::PNG . '" alt="pixel" /></p>'];
        yield 'youtube' => ['<iframe src="https://www.youtube.com/embed/abc123"></iframe>'];
        yield 'vimeo' => ['<iframe src="https://player.vimeo.com/video/123"></iframe>'];
    }

    public function testLinkInNewTabIsKept(): void
    {
        $form = $this->createForm();
        $form->submit('<a href="https://example.com" target="_blank">link</a>');

        self::assertStringContainsString('target="_blank"', $form->getData());
        self::assertStringContainsString('noopener', $form->getData());
    }

    #[DataProvider('removedProvider')]
    public function testIsRemoved(string $html, string $removed): void
    {
        $form = $this->createForm();
        $form->submit($html);

        self::assertStringNotContainsString($removed, $form->getData());
    }

    public static function removedProvider(): iterable
    {
        $svg = 'data:image/svg+xml;base64,' . base64_encode('<svg onload="alert(1)"></svg>');

        yield 'svg image' => ['<p><img src="' . $svg . '" alt="svg" /></p>', 'data:'];
        yield 'other iframe' => ['<iframe src="https://evil.example/x"></iframe>', 'evil.example'];
    }

    public function testNullStaysNull(): void
    {
        $form = $this->createForm();
        $form->submit(null);

        self::assertNull($form->getData());
    }

    public function testSanitizeOff(): void
    {
        $html = '<p onclick="go()">trusted</p>';
        $form = $this->createForm(['sanitize' => false]);
        $form->submit($html);

        self::assertSame($html, $form->getData());
    }

    public function testSanitizeIsOnByDefault(): void
    {
        $resolver = new OptionsResolver();
        (new CKEditorType(new CKEditorSanitizer()))->configureOptions($resolver);

        self::assertTrue($resolver->resolve()['sanitize']);
    }

    /**
     * The listener of CKEditorType on a textarea: the FOS parent type needs the CKEditor configuration.
     */
    private function createForm(array $options = []): FormInterface
    {
        $type = new CKEditorType(new CKEditorSanitizer());
        $resolver = new OptionsResolver();
        $type->configureOptions($resolver);

        $builder = $this->factory->createBuilder(TextareaType::class);
        $type->buildForm($builder, $resolver->resolve($options));

        return $builder->getForm();
    }
}
