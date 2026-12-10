<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Contracts\SanitizerInterface;
use Lle\CruditBundle\Form\Type\RichTextType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

/**
 * The rich text (lot 3.2.e): the widget of CruditUiBundle around the textarea of the field, what is sent is cleaned
 * by HtmlSanitizer, and what is shown too.
 */
class RichTextTest extends AppTestCase
{
    /**
     * @param array<string, mixed> $options
     */
    private function form(array $options = []): FormInterface
    {
        return static::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, null, ['csrf_protection' => false])->add('text', RichTextType::class, $options)->getForm();
    }

    private function idOf(string $name): int
    {
        $client = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return (int) $client->getId();
    }

    private function editor(): Crawler
    {
        return $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'))->filter('main form.crudit-form__form .crudit-ui-rich-text:not(.crudit-ui-rich-text--markdown)');
    }

    public function testTheTextareaIsTheFieldAndTheEditorIsHiddenWithoutJavaScript(): void
    {
        $editor = $this->editor();

        self::assertCount(1, $editor);
        self::assertCount(1, $editor->filter('textarea#client_presentation[name="client[presentation]"]'));
        self::assertNull($editor->filter('textarea')->attr('hidden'), 'the controller hides it, without JavaScript it is the field');
        self::assertNotNull($editor->filter('[role="toolbar"]')->attr('hidden'));
        self::assertNotNull($editor->filter('#client_presentation_editor')->attr('hidden'));
        self::assertSame('Formatting: Presentation', $editor->filter('[role="toolbar"]')->attr('aria-label'));
        self::assertSame('2lenet--crudit-ui-bundle--rich-text', $editor->attr('data-controller'));
    }

    public function testTheLabelHelpAndTooltipStayThoseOfTheRow(): void
    {
        $crawler = $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'));

        self::assertSame('Presentation', trim($crawler->filter('label[for="client_presentation"]')->text()));
        self::assertSame('client_presentation', $crawler->filter('.crudit-ui-rich-text > textarea')->attr('id'));
    }

    public function testAllTheToolsInTheirOrder(): void
    {
        $tools = $this->editor()->filter('[role="toolbar"] [data-tool]')->each(static fn (Crawler $tool): string => (string) $tool->attr('data-tool'));

        self::assertSame(['undo', 'redo', 'style', 'size', 'bold', 'italic', 'underline', 'color', 'background', 'align-left', 'align-center', 'align-right', 'align-justify', 'link', 'quote', 'bulleted-list', 'numbered-list', 'outdent', 'indent'], $tools);
        // The tools that are toggles say their state, the other ones do not
        $pressed = $this->editor()->filter('[role="toolbar"] [data-tool][aria-pressed]')->each(static fn (Crawler $tool): string => (string) $tool->attr('data-tool'));
        self::assertSame(['bold', 'italic', 'underline', 'align-left', 'align-center', 'align-right', 'align-justify', 'quote', 'bulleted-list', 'numbered-list'], $pressed);
        self::assertCount(1, $this->editor()->filter('dialog[id="client_presentation_link"]'));
    }

    public function testTheInputsOfTheLinkDialogAreNotFieldsOfTheForm(): void
    {
        $inputs = $this->editor()->filter('dialog input');

        self::assertGreaterThanOrEqual(2, \count($inputs));
        $inputs->each(function (Crawler $input): void {
            self::assertNotSame('', (string) $input->attr('form'), 'a form attribute that names nothing: not in the form');
            self::assertNull($input->attr('name'));
        });
    }

    public function testToolsAreAnOption(): void
    {
        $view = $this->form(['tools' => ['bold', 'italic', '|', 'link']])->createView();

        self::assertSame(['bold', 'italic', '|', 'link'], $view['text']->vars['crudit_rich_text_tools']);
    }

    public function testThePalettesAreOptions(): void
    {
        $view = $this->form(['colors' => ['brand' => '#0a5fff'], 'backgrounds' => ['soft' => '#EEF4FF']])->createView();

        self::assertSame(['brand' => '#0a5fff'], $view['text']->vars['crudit_rich_text_colors']);
        self::assertSame(['soft' => '#EEF4FF'], $view['text']->vars['crudit_rich_text_backgrounds']);
        self::assertNull($this->form()->createView()['text']->vars['crudit_rich_text_colors'], 'the default palettes are the ones of CruditUiBundle');
    }

    public function testAColourThatIsNotAHexIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(['colors' => ['red' => 'red']]);
    }

    public function testAnUnknownToolIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(['tools' => ['bold', 'sparkles']]);
    }

    public function testWhatIsSentIsCleaned(): void
    {
        $form = $this->form();
        $form->submit(['text' => '<p onclick="steal()" style="color:red">Hello <strong>you</strong><script>alert(1)</script> <a href="javascript:alert(1)">x</a> <a href="https://example.org/a" target="_blank">y</a></p><iframe src="https://evil.example"></iframe>']);

        $text = (string) $form->get('text')->getData();
        self::assertStringContainsString('<strong>you</strong>', $text);
        self::assertStringContainsString('<a href="https://example.org/a" rel="noopener noreferrer">y</a>', $text);
        foreach (['onclick', 'style', 'script', 'alert', 'javascript', 'iframe', 'target'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $text);
        }
    }

    public function testAnEmptyTextIsNull(): void
    {
        $form = $this->form();
        $form->submit(['text' => '']);

        self::assertNull($form->get('text')->getData());
    }

    public function testAnEmptyEditorIsNull(): void
    {
        foreach (['<p><br></p>', '<p>&nbsp;</p><p><br /></p>', "<p> \n</p>"] as $html) {
            $form = $this->form();
            $form->submit(['text' => $html]);

            self::assertNull($form->get('text')->getData(), $html);
        }
    }

    public function testATextWithARuleOrCodeIsNotEmpty(): void
    {
        foreach (['<hr />', '<pre>x</pre>', '<p>x</p>', '<p><strong> </strong></p><hr />'] as $html) {
            $form = $this->form();
            $form->submit(['text' => $html]);

            self::assertNotNull($form->get('text')->getData(), $html);
        }
    }

    public function testATextSentAsItWasReadIsNotCleaned(): void
    {
        $old = '<table class="ck"><tr><td>x</td></tr></table><p class="a">y</p>';
        $form = static::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, ['text' => $old], ['csrf_protection' => false])->add('text', RichTextType::class)->getForm();
        $form->submit(['text' => $old]);

        self::assertSame($old, $form->get('text')->getData());

        $form = static::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, ['text' => $old], ['csrf_protection' => false])->add('text', RichTextType::class)->getForm();
        $form->submit(['text' => $old . '<p>z</p>']);

        $text = (string) $form->get('text')->getData();
        self::assertStringContainsString('<p>z</p>', $text);
        self::assertStringNotContainsString('<table', $text, 'a changed text is cleaned');
        self::assertStringNotContainsString('class=', $text);
    }

    public function testTheSanitizerKeepsTheElementsOfTheEditorAndOfMarkdown(): void
    {
        $sanitizer = static::getContainer()->get(SanitizerInterface::class);
        $html = '<h2>A</h2><h3>B</h3><h4>C</h4><p>x<br />y</p><blockquote><p>q</p></blockquote><ul><li>a<ul><li>b</li></ul></li></ul><ol><li>c</li></ol><p><em>e</em> <code>c</code></p><pre>p</pre><hr />';

        self::assertSame($html, $sanitizer->sanitize($html));
        self::assertSame('', $sanitizer->sanitize(null));
        self::assertSame('', $sanitizer->sanitize('  '));
        self::assertSame("<p>\u{00A0}</p>", $sanitizer->sanitize('<p>&nbsp;</p>'), 'a blank line of the editor is kept');
    }

    public function testTheSanitizerDropsWhatIsNotInTheList(): void
    {
        $sanitizer = static::getContainer()->get(SanitizerInterface::class);

        self::assertSame('<p>t</p>', $sanitizer->sanitize('<p>t</p><table><tr><td><img src="x" onerror="y()"></td></tr></table><style>p{}</style>'));
        self::assertStringContainsString('href="/page"', $sanitizer->sanitize('<a href="/page">x</a>'));
        self::assertStringContainsString('href="tel:&#43;33123456789"', $sanitizer->sanitize('<a href="tel:&#43;33123456789">x</a>'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addressesOfAnotherSite(): iterable
    {
        yield 'two slashes' => ['//evil.example'];
        yield 'a slash and a backslash' => ['/\\evil.example'];
        yield 'two backslashes' => ['\\\\evil.example'];
        yield 'a tab in the slashes' => ["/\t/evil.example"];
        yield 'spaces before' => ['  //evil.example'];
    }

    /**
     */
    #[DataProvider('addressesOfAnotherSite')]
    public function testALinkThatLeadsToAnotherSiteWithoutASchemeLosesItsHref(string $address): void
    {
        $sanitizer = static::getContainer()->get(SanitizerInterface::class);

        self::assertSame('<p><a rel="noopener noreferrer">x</a></p>', $sanitizer->sanitize('<p><a href="' . $address . '">x</a></p>'));
    }

    public function testTheAddressesOfTheSiteAndTheSchemesOfTheListStay(): void
    {
        $sanitizer = static::getContainer()->get(SanitizerInterface::class);

        foreach (['/page', '/page/sub#b', '#top', 'https://example.org'] as $address) {
            self::assertStringContainsString('href="' . $address . '"', $sanitizer->sanitize('<a href="' . $address . '">x</a>'), $address);
        }
    }

    public function testTheSixSizesOfTheEditorStayAndNoOtherSize(): void
    {
        $sanitizer = static::getContainer()->get(SanitizerInterface::class);

        foreach (['0.7em', '0.85em', '1.25em', '1.5em', '1.75em', '2em'] as $size) {
            self::assertSame('<p><span style="font-size:' . $size . '">x</span></p>', $sanitizer->sanitize('<p><span style="font-size:' . $size . '">x</span></p>'), $size);
        }
        foreach (['large', '40px', '3em', '1.2em'] as $size) {
            self::assertSame('<p><span>x</span></p>', $sanitizer->sanitize('<p><span style="font-size:' . $size . '">x</span></p>'), $size);
        }
    }
}
