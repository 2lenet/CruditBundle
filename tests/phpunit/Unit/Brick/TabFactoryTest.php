<?php

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TabBrick\TabFactory;
use Lle\CruditBundle\Brick\TabBrick\TabView;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Resolver\ResourceResolver;
use phpunit\Unit\Builder\BrickBuilderTest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A refused tab, or a refused brick of a tab, is not built (no query, no form handled).
 */
class TabFactoryTest extends TestCase
{
    public function testRefusedTabsAndBricksAreNotBuilt(): void
    {
        $free = BrickBuilderTest::createBrickConfig(null);
        $granted = BrickBuilderTest::createBrickConfig('ROLE_GRANTED');
        $refused = BrickBuilderTest::createBrickConfig('ROLE_REFUSED');
        $inRefusedTab = BrickBuilderTest::createBrickConfig(null);

        $tabConfig = TabConfig::new()
            ->adds('tab.free', [$free, $granted, $refused])
            ->adds('tab.granted', [], 'ROLE_GRANTED')
            ->adds('tab.refused', [$inRefusedTab], 'ROLE_REFUSED');
        $crudConfig = BrickBuilderTest::createCrudConfig($this->createStub(DatasourceInterface::class));
        foreach (array_merge([$tabConfig], $tabConfig->getChildren()) as $k => $brickConfig) {
            $brickConfig->setCrudConfig($crudConfig)->setPageKey(CrudConfigInterface::SHOW)->setId('brick' . $k);
        }

        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $factory = BrickBuilderTest::createBrickFactory($built);
        $requestStack = new RequestStack();
        $requestStack->push(new Request());
        $tabFactory = new TabFactory(
            $this->createStub(ResourceResolver::class),
            $requestStack,
            BrickBuilderTest::createBrickBuilder($factory),
        );

        /** @var TabView[] $tabs */
        $tabs = $tabFactory->buildView($tabConfig)->getConfig()['tabs'];

        self::assertSame(['tab.free', 'tab.granted'], array_map(fn (TabView $tab) => $tab->getLabel(), array_values($tabs)));
        self::assertSame([$free, $granted], $built->getArrayCopy());
    }
}
