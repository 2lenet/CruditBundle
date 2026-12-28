<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\Tab;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TabBrick\TabFactory;
use Lle\CruditBundle\Brick\TabBrick\TabView;
use Lle\CruditBundle\Brick\TemplateBrick\TemplateConfig;
use Lle\CruditBundle\Builder\BrickBuilder;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Resolver\ResourceResolver;
use phpunit\Unit\Builder\BrickTestHelperTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The tabs as rendered (lot 3.3.b): only the tabs granted and shown, their bricks built, their counter, a form that
 * knows its tab.
 */
class TabFactoryTest extends TestCase
{
    use BrickTestHelperTrait;

    public function testOnlyTheTabsGrantedAndShown(): void
    {
        $built = [];
        $form = FormConfig::new();
        $config = TabConfig::new()
            ->add('tab.notes', TemplateConfig::new(['template' => 'notes.html.twig']), count: fn (\stdClass $record): int => \count($record->notes))
            ->add('tab.secret', TemplateConfig::new(['template' => 'secret.html.twig']), role: 'ROLE_SECRET')
            ->add('tab.hidden', TemplateConfig::new(['template' => 'hidden.html.twig']), displayIf: fn (?object $record): bool => false)
            ->add('tab.request', TemplateConfig::new(['template' => 'request.html.twig']), displayIfByRequest: fn (?Request $request): bool => $request?->query->has('all') ?? false)
            ->add('tab.edit', $form, role: 'ROLE_EDIT');

        $tabs = $this->tabs($config, ['ROLE_EDIT'], (object) ['notes' => [1, 2]], $built);

        self::assertSame(['notes', 'edit'], array_map(fn (TabView $tab) => $tab->getId(), $tabs));
        self::assertSame([2, null], array_map(fn (TabView $tab) => $tab->getCount(), $tabs));
        self::assertSame('tab.notes', $tabs[0]->getLabel());
        self::assertCount(1, $tabs[1]->getViews());
        // The bricks of a tab not granted are not built: its form is not bound
        self::assertCount(2, $built);
        self::assertSame('edit', $form->getTab());
    }

    public function testATabShownByTheRequest(): void
    {
        $built = [];
        $config = TabConfig::new()->add('tab.request', TemplateConfig::new(['template' => 'request.html.twig']), displayIfByRequest: fn (?Request $request): bool => $request?->query->has('all') ?? false);

        self::assertSame([], $this->tabs($config, [], (object) [], $built));
        self::assertCount(1, $this->tabs($config, [], (object) [], $built, ['all' => '1']));
    }

    public function testATabWithoutRoleNorRecord(): void
    {
        $built = [];
        $config = TabConfig::new()->addTab(Tab::new('tab.parts', [TemplateConfig::new(['template' => 'parts.html.twig'])])->setCount(fn (object $record): int => 1));

        $tabs = $this->tabs($config, [], null, $built);

        self::assertSame(['parts'], array_map(fn (TabView $tab) => $tab->getId(), $tabs));
        self::assertNull($tabs[0]->getCount(), 'no record, no counter');
    }

    public function testTheFormOfASublistIsInItsSublistAndTheCounterIsItsNumberOfElements(): void
    {
        $built = [];
        $sublist = SublistConfig::new('order', $this->createStub(CrudConfigInterface::class));
        $form = FormConfig::new()->setSublist('order');
        $config = TabConfig::new()
            ->adds('tab.parts', [$sublist, $form])
            ->addTab(Tab::new('tab.other', [SublistConfig::new('order', $this->createStub(CrudConfigInterface::class))])->setCount(null));

        $tabs = $this->tabs($config, [], (object) [], $built);

        self::assertSame(5, $tabs[0]->getCount(), 'the number of elements of the sublist');
        self::assertNull($tabs[1]->getCount(), 'a counter of its own wins, even null');
        self::assertCount(1, $tabs[0]->getViews(), 'the form is not a brick of the tab');
        $formView = $tabs[0]->getViews()[0]->getData()['add_form'];
        self::assertInstanceOf(BrickView::class, $formView);
        self::assertNull($formView->getData()['title'], 'its title is the heading of the section of the sublist');
        self::assertSame('form.add_part', $formView->getData()['add_title']);
        self::assertSame(5, $formView->getData()['section_level']);
    }

    public function testTheFormOfASublistNotGrantedIsNotBuilt(): void
    {
        $built = [];
        $form = FormConfig::new()->setSublist('order');
        $config = TabConfig::new()->adds('tab.parts', [
            SublistConfig::new('order', $this->createStub(CrudConfigInterface::class))->setRole('ROLE_NOBODY'),
            $form,
        ]);

        $tabs = $this->tabs($config, [], (object) [], $built);

        self::assertNotContains($form, $built, 'not built: not bound to a POST, as it is shown nowhere');
        self::assertSame([], $built, 'nor its sublist: no query for its list');
        self::assertSame([], $tabs, 'nothing to show: no tab, even with the form granted');
    }

    public function testTheCounterIgnoresASublistNotGranted(): void
    {
        $built = [];
        $config = TabConfig::new()
            ->adds('tab.parts', [
                SublistConfig::new('order', $this->createStub(CrudConfigInterface::class))->setRole('ROLE_NOBODY'),
            ])
            ->adds('tab.lines', [
                SublistConfig::new('order', $this->createStub(CrudConfigInterface::class))->setRole('ROLE_NOBODY'),
                SublistConfig::new('order', $this->createStub(CrudConfigInterface::class))->setRole('ROLE_LINES'),
            ]);

        $tabs = $this->tabs($config, ['ROLE_LINES'], (object) [], $built);

        self::assertSame(['tab.lines'], array_map(fn (TabView $tab) => $tab->getLabel(), $tabs), 'no brick granted: no tab');
        self::assertSame(5, $tabs[0]->getCount(), 'the first sublist granted');
    }

    public function testATabWithoutRoleIsShownWhenOneOfItsBricksIs(): void
    {
        $built = [];
        $brick = fn (?string $role): BrickConfigInterface => TemplateConfig::new(['template' => 'a.html.twig'])->setRole($role);
        $form = FormConfig::new();
        $form->setRole('ROLE_NOBODY');
        $config = TabConfig::new()
            ->adds('tab.all_refused', [$brick('ROLE_NOBODY'), $brick('ROLE_NOBODY')])
            ->adds('tab.form_refused', [$form])
            ->adds('tab.one_granted', [$brick('ROLE_NOBODY'), $brick('ROLE_LINES')])
            ->adds('tab.no_brick', [])
            ->adds('tab.explicit', [$brick('ROLE_NOBODY')], 'ROLE_TAB');

        $tabs = $this->tabs($config, ['ROLE_LINES', 'ROLE_TAB'], (object) [], $built);

        self::assertSame(
            ['tab.one_granted', 'tab.no_brick', 'tab.explicit'],
            array_map(fn (TabView $tab) => $tab->getLabel(), $tabs),
        );
    }

    public function testRefusedTabsAndBricksAreNotBuilt(): void
    {
        $free = self::createBrickConfig(null);
        $granted = self::createBrickConfig('ROLE_GRANTED');
        $refused = self::createBrickConfig('ROLE_REFUSED');
        $inRefusedTab = self::createBrickConfig(null);
        // checked by FormFactory with the resource
        $form = FormConfig::new();
        $form->setRole('ROLE_REFUSED');

        $tabConfig = TabConfig::new()
            ->adds('tab.free', [$free, $granted, $refused, $form])
            ->adds('tab.granted', [], 'ROLE_GRANTED')
            ->adds('tab.refused', [$inRefusedTab], 'ROLE_REFUSED');
        $crudConfig = self::createCrudConfig($this->createStub(DatasourceInterface::class));
        foreach (array_merge([$tabConfig], $tabConfig->getChildren()) as $k => $brickConfig) {
            $brickConfig->setCrudConfig($crudConfig)->setPageKey(CrudConfigInterface::SHOW)->setId('brick' . $k);
        }

        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $factory = self::createBrickFactory($built);
        $requestStack = new RequestStack();
        $requestStack->push(new Request());
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(fn (mixed $role): bool => 'ROLE_GRANTED' === $role);
        $tabFactory = new TabFactory(
            $this->createStub(ResourceResolver::class),
            $requestStack,
            self::createBrickBuilder($factory),
            $checker,
        );

        /** @var TabView[] $tabs */
        $tabs = $tabFactory->buildView($tabConfig)->getConfig()['tabs'];

        self::assertSame(['tab.free', 'tab.granted'], array_map(fn (TabView $tab) => $tab->getLabel(), array_values($tabs)));
        self::assertSame([$free, $granted, $form], $built->getArrayCopy());
    }

    /**
     * @param string[] $roles
     * @param BrickConfigInterface[] $built
     * @param array<string, string> $query
     *
     * @return TabView[]
     */
    private function tabs(TabConfig $config, array $roles, ?object $record, array &$built, array $query = []): array
    {
        $datasource = $this->createStub(DatasourceInterface::class);
        $datasource->method('get')->willReturn($record);
        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getDatasource')->willReturn($datasource);
        $crudConfig->method('getTranslationDomain')->willReturn('messages');
        $config->setCrudConfig($crudConfig);
        $config->setPageKey(CrudConfigInterface::SHOW);
        $config->setId('tabs');

        $builder = $this->createStub(BrickBuilder::class);
        $builder->method('buildBrick')->willReturnCallback(function (CrudConfigInterface $crud, string $pageKey, BrickConfigInterface $brick) use (&$built): BrickView {
            $built[] = $brick;
            $brick->setId('brick-' . \count($built));
            $brick->setCrudConfig($crud);
            $brick->setPageKey($pageKey);

            $view = new BrickView($brick);
            if ($brick instanceof SublistConfig) {
                $view->setConfig(['datasource_params' => (new DatasourceParams())->setCount(5)]);
                $view->setData(['add_form' => null]);
            } elseif ($brick instanceof FormConfig) {
                $view->setData(['title' => 'form.add_part']);
            }

            return $view;
        });
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(fn (mixed $role): bool => \in_array($role, $roles, true));

        $requestStack = new RequestStack();
        $requestStack->push(new Request(query: $query, attributes: ['id' => null === $record ? null : 7]));
        $factory = new TabFactory($this->createStub(ResourceResolver::class), $requestStack, $builder, $checker);

        /** @var TabView[] $tabs */
        $tabs = $factory->buildView($config)->getConfig()['tabs'];

        return $tabs;
    }
}
