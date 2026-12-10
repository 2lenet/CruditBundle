<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Client;
use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Controller\MarkdownPreviewController;
use Lle\CruditBundle\Form\Type\MarkdownType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

/**
 * The Markdown editor (lot 3.2.e): the widget of CruditUiBundle around the textarea of the field, a text kept as it is
 * typed, and a preview that comes from the server, converted and cleaned as the page shows it.
 */
class MarkdownTest extends AppTestCase
{
    private const string CONTROLLER = '2lenet--crudit-ui-bundle--markdown-editor';

    /**
     * @param array<string, mixed> $options
     */
    private function form(array $options = []): FormInterface
    {
        return static::getContainer()->get(FormFactoryInterface::class)->createBuilder(FormType::class, null, ['csrf_protection' => false])->add('text', MarkdownType::class, $options)->getForm();
    }

    private function idOf(string $name): int
    {
        $client = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Client::class)->findOneBy(['name' => $name]);
        self::assertNotNull($client);

        return (int) $client->getId();
    }

    private function editor(): Crawler
    {
        return $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'))->filter('main form.crudit-form__form .crudit-ui-rich-text--markdown');
    }

    /**
     * @param array<string, string> $parameters
     */
    private function preview(array $parameters, string $method = 'POST'): string
    {
        $this->client->request($method, '/crudit/markdown/preview', $parameters);

        return (string) $this->client->getResponse()->getContent();
    }

    private function token(): string
    {
        return (string) $this->editor()->attr('data-' . self::CONTROLLER . '-token-value');
    }

    public function testTheTextareaIsTheFieldAndTheToolbarIsHiddenWithoutJavaScript(): void
    {
        $editor = $this->editor();

        self::assertCount(1, $editor);
        self::assertCount(1, $editor->filter('textarea#client_instructions[name="client[instructions]"]'));
        self::assertNull($editor->filter('textarea')->attr('hidden'), 'it is the field, as it is typed');
        self::assertNotNull($editor->filter('[role="toolbar"]')->attr('hidden'));
        self::assertNotNull($editor->filter('#client_instructions_preview')->attr('hidden'));
        self::assertSame('Formatting: Instructions', $editor->filter('[role="toolbar"]')->attr('aria-label'));
        self::assertSame(self::CONTROLLER, $editor->attr('data-controller'));
    }

    public function testTheLabelAndTheHelpStayThoseOfTheRow(): void
    {
        $crawler = $this->client->request('GET', '/client/edit/' . $this->idOf('Alice'));

        self::assertSame('Instructions', trim($crawler->filter('label[for="client_instructions"]')->text()));
        self::assertStringContainsString('Written in Markdown', $crawler->filter('#client_instructions_help')->text());
        self::assertStringContainsString('client_instructions_help', (string) $crawler->filter('#client_instructions')->attr('aria-describedby'));
    }

    public function testAllTheToolsInTheirOrder(): void
    {
        $tools = $this->editor()->filter('[role="toolbar"] [data-tool]')->each(static fn (Crawler $tool): string => (string) $tool->attr('data-tool'));

        self::assertSame(['undo', 'redo', 'style', 'bold', 'italic', 'link', 'quote', 'code', 'bulleted-list', 'numbered-list', 'outdent', 'indent', 'preview'], $tools);
        $pressed = $this->editor()->filter('[role="toolbar"] [data-tool][aria-pressed]')->each(static fn (Crawler $tool): string => (string) $tool->attr('data-tool'));
        self::assertSame(['bold', 'italic', 'quote', 'code', 'bulleted-list', 'numbered-list', 'preview'], $pressed);
        self::assertCount(1, $this->editor()->filter('dialog[id="client_instructions_link"]'));
    }

    public function testTheStyleMenuListsTheLevelsOfHeading(): void
    {
        $items = $this->editor()->filter('#client_instructions_style [data-value]')->each(static fn (Crawler $item): string => (string) $item->attr('data-value'));

        self::assertSame(['p', 'h2', 'h3', 'h4'], $items);
    }

    public function testThePreviewKnowsItsRouteAndItsToken(): void
    {
        $editor = $this->editor();

        self::assertSame('/crudit/markdown/preview', $editor->attr('data-' . self::CONTROLLER . '-preview-url-value'));
        self::assertNotSame('', $this->token());
    }

    public function testTheInputsOfTheLinkDialogAreNotFieldsOfTheForm(): void
    {
        $this->editor()->filter('dialog input')->each(function (Crawler $input): void {
            self::assertNotSame('', (string) $input->attr('form'));
            self::assertNull($input->attr('name'));
        });
    }

    public function testThePreviewIsTheHtmlOfThePage(): void
    {
        $html = $this->preview(['markdown' => "# Title\n\nA **bold** word, a [link](https://example.org) & more.\n\n> quote\n\n- one\n- two", '_token' => $this->token()]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('text/html', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        // The headings start at h4, under those of the page, as in the field
        self::assertStringContainsString('<h4>Title</h4>', $html);
        self::assertStringContainsString('<strong>bold</strong>', $html);
        self::assertStringContainsString('<a href="https://example.org" rel="noopener noreferrer">link</a>', $html);
        self::assertStringContainsString('&amp; more', $html);
        self::assertStringContainsString('<blockquote>', $html);
        self::assertStringContainsString('<li>two</li>', $html);
    }

    public function testThePreviewIsCleaned(): void
    {
        $html = $this->preview(['markdown' => "Hello <script>alert(1)</script> <img src=x onerror=alert(1)> [x](javascript:alert(1)) <iframe src=\"https://evil.example\"></iframe>", '_token' => $this->token()]);

        foreach (['script', 'alert', 'onerror', 'javascript', 'iframe', '<img'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
        self::assertStringContainsString('Hello', $html);
    }

    public function testAnEmptyTextIsAnEmptyPreview(): void
    {
        self::assertSame('', trim($this->preview(['markdown' => '', '_token' => $this->token()])));
    }

    public function testAWrongTokenIsRefused(): void
    {
        $this->editor();
        $this->preview(['markdown' => 'x', '_token' => 'nope']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());

        $this->preview(['markdown' => 'x']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testThePreviewNeedsAText(): void
    {
        $this->preview(['_token' => $this->token()]);

        self::assertSame(400, $this->client->getResponse()->getStatusCode());
    }

    public function testAVeryLongTextIsRefused(): void
    {
        $this->preview(['markdown' => str_repeat('a', MarkdownPreviewController::MAX_LENGTH + 1), '_token' => $this->token()]);

        self::assertSame(413, $this->client->getResponse()->getStatusCode());
    }

    public function testThePreviewIsPostOnly(): void
    {
        $this->preview([], 'GET');

        self::assertSame(405, $this->client->getResponse()->getStatusCode());
    }

    // A view is built in a request, which has a session (the token of the preview is kept there)
    private function inARequest(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        static::getContainer()->get(RequestStack::class)->push($request);
    }

    public function testToolsAreAnOption(): void
    {
        $this->inARequest();
        $view = $this->form(['tools' => ['bold', 'italic', '|', 'link', 'preview']])->createView();

        self::assertSame(['bold', 'italic', '|', 'link', 'preview'], $view['text']->vars['crudit_markdown_tools']);
        self::assertSame('/crudit/markdown/preview', $view['text']->vars['crudit_markdown_preview_url']);
        self::assertNotNull($view['text']->vars['crudit_markdown_preview_token']);
    }

    public function testWithoutPreviewThereIsNoPreviewTool(): void
    {
        $this->inARequest();
        $view = $this->form(['preview' => false])->createView();

        self::assertNotContains('preview', $view['text']->vars['crudit_markdown_tools']);
        self::assertNull($view['text']->vars['crudit_markdown_preview_url']);
        self::assertNull($view['text']->vars['crudit_markdown_preview_token']);
    }

    public function testWithoutASessionThereIsNoPreviewTool(): void
    {
        // No request, so no session for the token (a command, a mail): the form is rendered without a preview
        $view = $this->form()->createView();

        self::assertNotContains('preview', $view['text']->vars['crudit_markdown_tools']);
        self::assertNull($view['text']->vars['crudit_markdown_preview_url']);
        self::assertNull($view['text']->vars['crudit_markdown_preview_token']);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function emptyToolbars(): iterable
    {
        yield 'none' => [[]];
        yield 'only a separator' => [['|']];
    }

    /**
     * @param list<string> $tools
     */
    #[DataProvider('emptyToolbars')]
    public function testAnEmptyToolbarIsRefused(array $tools): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(['tools' => $tools]);
    }

    public function testAnUnknownToolIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->form(['tools' => ['bold', 'sparkles']]);
    }

    public function testTheMarkdownIsKeptAsItIsTyped(): void
    {
        // HtmlSanitizer would write &gt; for the quote and &amp; for the ampersand: the Markdown would not be one any more
        $markdown = "# Title\n\n> A quote & more\n\n1. one\n2. two\n\n<b>raw</b> `code`";
        $form = $this->form();
        $form->submit(['text' => $markdown]);

        self::assertSame($markdown, $form->get('text')->getData());
    }
}
