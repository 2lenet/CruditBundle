<?php

declare(strict_types=1);

namespace phpunit\Unit\Twig;

use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Path;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * An action whose role is not granted renders nothing: no url, no modal (with its url and token), no batch form.
 * ROLE_GRANTED is granted, any other role is refused.
 */
class ActionRoleTemplateTest extends TestCase
{
    private function createTwig(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../../src/Resources/views', 'LleCrudit');
        $twig = new Environment(
            new ChainLoader([new ArrayLoader(['modal' => 'MODAL {{ id }}']), $loader]),
            ['strict_variables' => true],
        );
        $twig->addFunction(new TwigFunction('path', fn(string $route, array $params = []) => '/' . $route));
        $twig->addFunction(
            new TwigFunction('is_granted', fn(string $role, mixed $subject = null) => $role === 'ROLE_GRANTED')
        );
        $twig->addFunction(new TwigFunction('absolute_url', fn(string $url) => $url));
        $twig->addFunction(new TwigFunction('crudit_hide_if_disabled', fn(mixed $action) => false));
        $twig->addFunction(new TwigFunction(
            'form_start',
            fn(mixed $form, array $options = []) => 'FORM ' . $options['attr']['id'],
            ['is_safe' => ['html']],
        ));
        $twig->addFunction(new TwigFunction('form_widget', fn(mixed $f) => '', ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('form_label', fn(mixed $f) => '', ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('form_end', fn(mixed $form) => '/FORM', ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('trans', fn(string $id, ?array $parameters = [], ?string $domain = null) => $id));

        return $twig;
    }

    private function createAction(string $name, string $role): ItemAction
    {
        return ItemAction::new('action.' . $name, Path::new('route_' . $name))
            ->setRole($role)
            ->setModal('modal');
    }

    private function createBatchAction(string $name, string $role): ListAction
    {
        return ListAction::new('action.' . $name, Path::new('route_' . $name))
            ->setIsBatch()
            ->setRole($role)
            ->setModal('modal');
    }

    public function testRefusedBatchActionRendersNeitherLinkNorModalNorForm(): void
    {
        $granted = $this->createBatchAction('granted', 'ROLE_GRANTED');
        $refused = $this->createBatchAction('refused', 'ROLE_REFUSED');
        $view = [
            'id' => 'v',
            'config' => ['translation_domain' => null, 'datasource_params' => ['count' => 1, 'limit' => 10]],
            'data' => ['batch_actions' => [
                ['action' => $granted, 'form' => ''],
                ['action' => $refused, 'form' => ['children' => []]],
            ]],
        ];

        $html = $this->createTwig()->render('@LleCrudit/brick/list_items/actions/_batch_actions.html.twig', [
            'view' => $view,
        ]);

        self::assertStringContainsString('MODAL modal_' . $granted->getId(), $html);
        self::assertStringContainsString('action.granted', $html);
        self::assertStringNotContainsString('FORM', $html);
        self::assertStringNotContainsString('refused', $html);
        self::assertStringNotContainsString($refused->getId(), $html);
    }

    public function testRefusedActionOfAListLineRendersNoModal(): void
    {
        $template = '@LleCrudit/brick/list_items/actions/_actions.html.twig';
        $twig = $this->createTwig();
        $line = ['resource' => new class {
            public int $id = 1;
        }, 'id' => 1];
        $view = ['config' => ['translation_domain' => null]];
        $app = ['request' => new Request()];

        $granted = $this->createAction('granted', 'ROLE_GRANTED');
        $refused = $this->createAction('refused', 'ROLE_REFUSED');

        $html = $twig->render($template, ['action' => $granted, 'line' => $line, 'view' => $view, 'app' => $app]);
        self::assertStringContainsString('MODAL modal_' . $granted->getId() . '1', $html);

        $html = $twig->render($template, ['action' => $refused, 'line' => $line, 'view' => $view, 'app' => $app]);
        self::assertStringNotContainsString('MODAL', $html);
        self::assertStringNotContainsString('route_refused', $html);
    }

    public function testChildrenOfAMenuTitleAreFilteredByRole(): void
    {
        $twig = $this->createTwig();
        $twig->addGlobal('crudit', new class {
            public function template(string $t): string
            {
                return 'child';
            }
        });
        $twig->setLoader(
            new ChainLoader([new ArrayLoader(['child' => 'CHILD {{ element.id }}']), $twig->getLoader()])
        );

        $html = $twig->render('@LleCrudit/layout/sb_admin/elements/_title.html.twig', ['element' => [
            'cssClass' => null,
            'libelle' => 'menu.title',
            'children' => [
                ['id' => 'granted', 'role' => 'ROLE_GRANTED', 'template' => 'child'],
                ['id' => 'refused', 'role' => 'ROLE_REFUSED', 'template' => 'child'],
            ],
        ]]);

        self::assertStringContainsString('CHILD granted', $html);
        self::assertStringNotContainsString('refused', $html);
    }
}
