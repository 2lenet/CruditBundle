<?php

namespace phpunit\Unit\Builder;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\TabBrick\Tab;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Path;
use phpunit\Unit\DeprecationCaptureTrait;
use PHPUnit\Framework\TestCase;

/**
 * The role of a brick is checked before the brick is built: a form brick handles and saves its form in buildView().
 */
class BrickBuilderTest extends TestCase
{
    use BrickTestHelperTrait;
    use DeprecationCaptureTrait;

    public function testBricksAreBuiltOnlyWhenTheirRoleIsGranted(): void
    {
        $free = self::createBrickConfig(null);
        $granted = self::createBrickConfig('ROLE_GRANTED');
        $refused = self::createBrickConfig('ROLE_REFUSED');
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $factory = self::createBrickFactory($built);
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$free, $granted, $refused]],
        );

        $views = self::createBrickBuilder($factory)->build($crudConfig, CrudConfigInterface::SHOW);

        self::assertSame([$free, $granted], $built->getArrayCopy());
        self::assertCount(2, $views);
    }

    public function testIsRoleGranted(): void
    {
        $brickBuilder = self::createBrickBuilder(self::createBrickFactory(new \ArrayObject()));

        self::assertTrue($brickBuilder->isRoleGranted(null));
        self::assertTrue($brickBuilder->isRoleGranted(''));
        self::assertTrue($brickBuilder->isRoleGranted('ROLE_GRANTED'));
        self::assertFalse($brickBuilder->isRoleGranted('ROLE_REFUSED'));
    }

    /**
     * getView() builds a brick of a tab only if the tab, the brick and the tab brick itself are granted.
     */
    public function testGetViewChecksTheRolesOfTheTabsAndParents(): void
    {
        $inRefusedTab = self::createBrickConfig('ROLE_GRANTED');
        $inGrantedTab = self::createBrickConfig('ROLE_GRANTED');
        $refusedInGrantedTab = self::createBrickConfig('ROLE_REFUSED');
        $tabs = TabConfig::new()
            ->addTab(Tab::new('refused', [$inRefusedTab])->setRole('ROLE_REFUSED'))
            ->addTab(Tab::new('granted', [$inGrantedTab, $refusedInGrantedTab])->setRole('ROLE_GRANTED'));
        $inRefusedParent = self::createBrickConfig('ROLE_GRANTED');
        $refusedTabs = TabConfig::new()
            ->addTab(Tab::new('granted', [$inRefusedParent])->setRole('ROLE_GRANTED'));
        $refusedTabs->setRole('ROLE_REFUSED');
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $brickBuilder = self::createBrickBuilder(self::createBrickFactory($built));
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$tabs, $refusedTabs]],
        );
        // Computes the ids of the bricks.
        $brickBuilder->getView($crudConfig, 'unknown');

        self::assertNull($brickBuilder->getView($crudConfig, $inRefusedTab->getId()));
        self::assertNull($brickBuilder->getView($crudConfig, $refusedInGrantedTab->getId()));
        self::assertNull($brickBuilder->getView($crudConfig, $inRefusedParent->getId()));
        self::assertNotNull($brickBuilder->getView($crudConfig, $inGrantedTab->getId()));
        self::assertSame([$inGrantedTab], $built->getArrayCopy());
    }

    /**
     * A tab and a brick of a tab without role get a default role, that the user must have.
     */
    public function testATabAndItsBricksWithoutRoleRequireTheirDefaultRole(): void
    {
        $brick = self::createBrickConfig(null);
        $tabs = TabConfig::new()->addTab(Tab::new('tab.infos', [$brick]));
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $brickBuilder = self::createBrickBuilder(self::createBrickFactory($built));
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$tabs]],
        );

        $brickBuilder->getView($crudConfig, 'unknown');

        self::assertStringStartsWith('ROLE_', (string)$tabs->getTabs()[0]->getRole());
        self::assertStringEndsWith('_TAB_INFOS', (string)$tabs->getTabs()[0]->getRole());
        self::assertStringEndsWith('_INFOS', (string)$brick->getRole());
        self::assertNull($brickBuilder->getView($crudConfig, $brick->getId()));
        self::assertSame([], $built->getArrayCopy());
    }

    /**
     * The actions of the list, links and sublist bricks without role get a default role.
     */
    public function testTheActionsWithoutRoleGetTheirDefaultRole(): void
    {
        $path = Path::new('app_crudit_book_copy');
        $copy = ItemAction::new('action.book.copy', $path);
        $custom = ItemAction::new('action.book.archive', $path)->setRole('ROLE_CUSTOM');
        $batch = ListAction::new('action.book.print', $path)->setIsBatch();
        $link = ListAction::new('action.book.import', $path);
        $list = ListConfig::new()->setActions([$copy, $custom])->setBatchActions([$batch]);
        $links = LinksConfig::new()->setActions([$link]);
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::INDEX => [$links, $list]],
        );

        self::createBrickBuilder(self::createBrickFactory(new \ArrayObject()))->getView($crudConfig, 'unknown');

        self::assertSame('ROLE_BOOK_ACTION_COPY', $copy->getRole());
        self::assertSame('ROLE_CUSTOM', $custom->getRole());
        self::assertSame('ROLE_BOOK_ACTIONBATCH_PRINT', $batch->getRole());
        self::assertSame('ROLE_BOOK_ACTION_IMPORT', $link->getRole());
    }

    public function testWithoutAuthorizationCheckerEveryBrickIsBuilt(): void
    {
        $refused = self::createBrickConfig('ROLE_REFUSED');
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$refused]],
        );

        $deprecations = self::captureDeprecations(function () use ($built, $crudConfig): void {
            $builder = self::createBrickBuilder(self::createBrickFactory($built), false);
            $builder->build($crudConfig, CrudConfigInterface::SHOW);
            self::assertTrue($builder->isRoleGranted('ROLE_REFUSED'));
        });

        self::assertSame([$refused], $built->getArrayCopy());
        self::assertCount(1, $deprecations);
        self::assertStringContainsString('BrickBuilder" without an authorization checker is deprecated', $deprecations[0]);
    }

    public function testWithAuthorizationCheckerNothingIsDeprecated(): void
    {
        $deprecations = self::captureDeprecations(
            fn() => self::createBrickBuilder(self::createBrickFactory(new \ArrayObject())),
        );

        self::assertSame([], $deprecations);
    }

    /**
     * The role of a form brick inside a tab is checked by FormFactory with the resource.
     */
    public function testRoleOfAFormInATabIsLeftToFormFactory(): void
    {
        $form = FormConfig::new();
        $form->setRole('ROLE_REFUSED');
        $tabs = TabConfig::new()->addTab(Tab::new('granted', [$form])->setRole('ROLE_GRANTED'));
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $brickBuilder = self::createBrickBuilder(self::createBrickFactory($built));
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$tabs]],
        );
        $brickBuilder->getView($crudConfig, 'unknown');

        self::assertTrue($brickBuilder->isChildRoleGranted($form));
        self::assertNotNull($brickBuilder->getView($crudConfig, $form->getId()));
        self::assertFalse($brickBuilder->isChildRoleGranted(self::createBrickConfig('ROLE_REFUSED')));
    }
}
