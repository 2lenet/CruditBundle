<?php

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TabBrick\TabFactory;
use Lle\CruditBundle\Brick\TabBrick\TabView;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Resolver\ResourceResolver;
use phpunit\Unit\Builder\BrickTestHelperTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A refused tab, or a refused brick of a tab, is not built (no query, no form handled).
 */
class TabFactoryTest extends TestCase
{
    use BrickTestHelperTrait;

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
        $tabFactory = new TabFactory(
            $this->createStub(ResourceResolver::class),
            $requestStack,
            self::createBrickBuilder($factory),
        );

        /** @var TabView[] $tabs */
        $tabs = $tabFactory->buildView($tabConfig)->getConfig()['tabs'];

        self::assertSame(['tab.free', 'tab.granted'], array_map(fn (TabView $tab) => $tab->getLabel(), array_values($tabs)));
        self::assertSame([$free, $granted, $form], $built->getArrayCopy());
    }

    public function testATabWithoutRoleIsDisplayedWhenOneOfItsBricksIs(): void
    {
        $tabs = $this->buildTabs(
            TabConfig::new()
                ->adds('tab.all_refused', [self::createBrickConfig('ROLE_REFUSED'), self::createBrickConfig('ROLE_REFUSED')])
                ->adds('tab.one_granted', [self::createBrickConfig('ROLE_REFUSED'), self::createBrickConfig('ROLE_GRANTED')])
                ->adds('tab.no_brick', []),
        );

        self::assertSame(['tab.one_granted', 'tab.no_brick'], $tabs);
    }

    public function testATabWithAGrantedRoleIsDisplayedEvenWhenAllItsBricksAreRefused(): void
    {
        $tabs = $this->buildTabs(
            TabConfig::new()->adds('tab.explicit', [self::createBrickConfig('ROLE_REFUSED')], 'ROLE_GRANTED'),
        );

        self::assertSame(['tab.explicit'], $tabs);
    }

    /** @return string[] labels of the displayed tabs */
    private function buildTabs(TabConfig $tabConfig): array
    {
        $crudConfig = self::createCrudConfig($this->createStub(DatasourceInterface::class));
        foreach (array_merge([$tabConfig], $tabConfig->getChildren()) as $k => $brickConfig) {
            $brickConfig->setCrudConfig($crudConfig)->setPageKey(CrudConfigInterface::SHOW)->setId('brick' . $k);
        }
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $requestStack = new RequestStack();
        $requestStack->push(new Request());
        $tabFactory = new TabFactory(
            $this->createStub(ResourceResolver::class),
            $requestStack,
            self::createBrickBuilder(self::createBrickFactory($built)),
        );

        /** @var TabView[] $tabs */
        $tabs = $tabFactory->buildView($tabConfig)->getConfig()['tabs'];

        return array_map(fn (TabView $tab) => $tab->getLabel(), array_values($tabs));
    }
}
