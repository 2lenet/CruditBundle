<?php

declare(strict_types=1);

namespace phpunit\Unit\Form\Type;

use Lle\CruditBundle\Contracts\SanitizerInterface;
use Lle\CruditBundle\Form\Type\RichTextType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;

/**
 * An empty text is null, but a text with an element that `lle_crudit.sanitizer.extra_elements` allows (img, iframe…) is
 * not empty even without a word: the sanitizer is replaced by one that returns what it is given, as if the project
 * allowed these elements.
 */
class RichTextTypeTest extends TestCase
{
    private function submit(string $html): ?string
    {
        $sanitizer = new class() implements SanitizerInterface {
            public function sanitize(?string $dirtyHtml = ''): string
            {
                return (string) $dirtyHtml;
            }
        };
        $form = Forms::createFormFactoryBuilder()->addType(new RichTextType($sanitizer))->getFormFactory()
            ->createBuilder(FormType::class, null, ['csrf_protection' => false])->add('text', RichTextType::class)->getForm();
        $form->submit(['text' => $html]);

        return $form->get('text')->getData();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textsWithoutAWord(): iterable
    {
        yield 'an image' => ['<p><img src="https://example.org/a.png" alt=""></p>'];
        yield 'an iframe' => ['<p><iframe src="https://example.org"></iframe></p>'];
        yield 'a video' => ['<video src="https://example.org/a.mp4"></video>'];
        yield 'a rule' => ['<hr>'];
        yield 'code' => ['<pre><code> </code></pre>'];
    }

    #[DataProvider('textsWithoutAWord')]
    public function testATextWithAnImageOrAnotherElementIsNotEmpty(string $html): void
    {
        self::assertSame($html, $this->submit($html));
    }

    public function testFormattingWithoutTextIsEmpty(): void
    {
        self::assertNull($this->submit('<p><br></p><p><strong> </strong>&nbsp;</p>'));
    }
}
