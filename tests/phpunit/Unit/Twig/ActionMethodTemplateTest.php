<?php

namespace phpunit\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The method is not in ActionInterface: an action without it is sent in GET.
 */
class ActionMethodTemplateTest extends TestCase
{
    private const array TEMPLATES = [
        '@LleCrudit/brick/links/actions/_action.html.twig',
        '@LleCrudit/brick/list_items/actions/_action.html.twig',
    ];

    public function testActionWithoutMethodIsALink(): void
    {
        foreach (self::TEMPLATES as $template) {
            $html = $this->render($template, []);

            self::assertStringContainsString('href="/order/archive/1"', $html, $template);
            self::assertStringNotContainsString('data-crudit-post', $html, $template);
        }
    }

    public function testPostActionIsSentWithTheToken(): void
    {
        foreach (self::TEMPLATES as $template) {
            $html = $this->render($template, ['method' => 'POST']);

            self::assertStringContainsString('data-crudit-post="/order/archive/1"', $html, $template);
        }
    }

    public function testConfirmModalWithoutMethodIsGet(): void
    {
        foreach (self::TEMPLATES as $template) {
            $html = $this->render($template, ['confirmModal' => true]);

            self::assertStringContainsString('data-confirm-method="GET"', $html, $template);
        }
    }

    /**
     * @param array<string, mixed> $action
     */
    private function render(string $template, array $action): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../../src/Resources/views', 'LleCrudit');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('path', fn(string $route, array $params = []) => '/order/archive/1'));
        $twig->addFunction(new TwigFunction('absolute_url', fn(string $url) => $url));
        $twig->addFilter(new TwigFilter('trans', fn(string $id, ?string $domain = null) => $id));

        return $twig->render($template, [
            'action' => $action + [
                'url' => '/order/archive/1',
                'path' => ['route' => 'app_crudit_order_archive'],
                'label' => 'action.archive',
                'modal' => null,
                'confirmModal' => false,
                'icon' => null,
                'hideLabel' => true,
                'disabled' => false,
            ],
            'disabled' => false,
            'params' => ['id' => 1],
            'view' => ['config' => ['translation_domain' => 'messages']],
            'resource' => null,
            'line' => ['id' => 1, 'resource' => ['id' => 1]],
        ]);
    }
}
