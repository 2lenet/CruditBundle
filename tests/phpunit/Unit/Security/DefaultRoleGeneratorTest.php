<?php

declare(strict_types=1);

namespace phpunit\Unit\Security;

use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TemplateBrick\TemplateConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Action\PrintAction;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Security\DefaultRoleGenerator;
use phpunit\Unit\Builder\BrickTestHelperTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DefaultRoleGeneratorTest extends TestCase
{
    use BrickTestHelperTrait;

    #[DataProvider('tabLabels')]
    public function testTabRole(string $label, string $expected): void
    {
        $this->assertSame($expected, DefaultRoleGenerator::tab('BOOK', $label));
    }

    public static function tabLabels(): iterable
    {
        yield 'simple' => ['tab.infos', 'ROLE_BOOK_TAB_INFOS'];
        yield 'no underscore: it would add a part to the role' => [
            'tab.delivery_billing',
            'ROLE_BOOK_TAB_DELIVERYBILLING',
        ];
        yield 'dots, dashes and spaces' => ['tab.a-b c.d', 'ROLE_BOOK_TAB_ABCD'];
        yield 'without the tab. prefix' => ['infos', 'ROLE_BOOK_TAB_INFOS'];
    }

    public function testBrickRoleUsesTheTypeOfTheBrickWithoutConfigNorBrick(): void
    {
        $this->assertSame(
            'ROLE_BOOK_TEMPLATE_DELIVERYBILLING',
            DefaultRoleGenerator::brick('BOOK', TemplateConfig::new(), 'tab.delivery_billing'),
        );
        $this->assertSame(
            'ROLE_BOOK_HISTORY_HISTORY',
            DefaultRoleGenerator::brick('BOOK', HistoryConfig::new(), 'tab.history'),
        );
        $this->assertSame('ENTITYFILE', DefaultRoleGenerator::brickType(new EntityFileBrickConfig([])));
    }

    public function testApplyToTabConfigFillsOnlyMissingRoles(): void
    {
        $custom = TemplateConfig::new()->setRole('ROLE_CUSTOM_BRICK');
        $generated = HistoryConfig::new();

        $tabConfig = TabConfig::new()
            ->adds('tab.infos', [$custom, $generated])
            ->adds('tab.other', [TemplateConfig::new()], 'ROLE_CUSTOM_TAB');

        DefaultRoleGenerator::applyToTabConfig('BOOK', $tabConfig);

        $tabs = $tabConfig->getTabs();
        $this->assertNull($tabs[0]->getRole());
        $this->assertSame('ROLE_CUSTOM_BRICK', $custom->getRole());
        $this->assertSame('ROLE_BOOK_HISTORY_INFOS', $generated->getRole());
        $this->assertSame('ROLE_CUSTOM_TAB', $tabs[1]->getRole());
        $this->assertSame('ROLE_BOOK_TEMPLATE_OTHER', $tabs[1]->getBricks()[0]->getRole());
    }

    public function testActionRoleIsTheLastPartOfTheLabel(): void
    {
        $path = Path::new('app_crudit_book_copy');

        $this->assertSame(
            'ROLE_BOOK_ACTION_COPY',
            DefaultRoleGenerator::action('BOOK', ItemAction::new('action.book.copy', $path)),
        );
        $this->assertSame(
            'ROLE_BOOK_ACTION_EXPORTXML',
            DefaultRoleGenerator::action('BOOK', ItemAction::new('action.book.export_xml', $path)),
        );
        $this->assertSame(
            'ROLE_BOOK_ACTIONBATCH_GENERATEBL',
            DefaultRoleGenerator::action('BOOK', ListAction::new('action.batch.generate_bl', $path)->setIsBatch()),
        );
        $this->assertSame(
            'ROLE_BOOK_ACTION_GENERATEBL',
            DefaultRoleGenerator::action('BOOK', ListAction::new('action.batch.generate_bl', $path)),
        );
    }

    public function testAnActionWithoutPath(): void
    {
        $action = PrintAction::new('action.print_label');
        DefaultRoleGenerator::applyToActions('BOOK', [$action]);

        $this->assertSame('ROLE_BOOK_ACTION_PRINTLABEL', $action->getRole());
    }

    public function testBackToTheListRequiresTheRoleOfTheList(): void
    {
        $this->assertSame(
            'ROLE_BOOK_INDEX',
            DefaultRoleGenerator::action('BOOK', ItemAction::new('action.back', Path::new('app_crudit_book_index'))->setBack()),
        );
    }

    public function testApplyToActionsKeepsTheRolesAndGivesRolesToTheActionsOfADropdown(): void
    {
        $path = Path::new('app_crudit_book_copy');
        $custom = ItemAction::new('action.book.copy', $path)->setRole('ROLE_CUSTOM');
        $generated = ItemAction::new('action.book.archive', $path);
        $inDropdown = ItemAction::new('action.book.print', $path);
        $dropdown = DropdownAction::new('action.book.more', ['group' => [$inDropdown]]);

        DefaultRoleGenerator::applyToActions('BOOK', [$custom, $generated, $dropdown]);

        $this->assertSame('ROLE_CUSTOM', $custom->getRole());
        $this->assertSame('ROLE_BOOK_ACTION_ARCHIVE', $generated->getRole());
        $this->assertSame('ROLE_BOOK_ACTION_PRINT', $inDropdown->getRole());
        $this->assertNull($dropdown->getRole());
    }

    public function testAnActionToTheRouteOfACrudRequiresTheRoleOfTheRoute(): void
    {
        $configs = [self::createCrudConfig($this->createStub(DatasourceInterface::class))];
        $show = ItemAction::new('action.book.see_book', Path::new('app_crudit_book_show'));
        $other = ItemAction::new('action.author.copy', Path::new('app_crudit_author_copy'));
        $unknown = ItemAction::new('action.author.see', Path::new('app_crudit_author_show'));

        DefaultRoleGenerator::applyToActions('AUTHOR', [$show, $other, $unknown], $configs);

        // "see the book" from the page of an author
        $this->assertSame('ROLE_BOOK_SHOW', $show->getRole());
        // a route that is not one of a crud, a crud that is not known
        $this->assertSame('ROLE_AUTHOR_ACTION_COPY', $other->getRole());
        $this->assertSame('ROLE_AUTHOR_ACTION_SEE', $unknown->getRole());
    }

    public function testBrickActionsAreTheActionsAndTheBatchActionsOfAList(): void
    {
        $item = ItemAction::new('action.book.copy', Path::new('app_crudit_book_copy'));
        $batch = ListAction::new('action.book.print', Path::new('app_crudit_book_print'))->setIsBatch();
        $list = ListConfig::new()->setActions([$item])->setBatchActions([$batch]);

        $this->assertSame([$item, $batch], DefaultRoleGenerator::brickActions($list));
    }

    public function testBrickActionsAreTheActionsOfALinksAndOfASublist(): void
    {
        $link = ListAction::new('action.book.import', Path::new('app_crudit_book_import'));
        $unlink = ItemAction::new('action.author.unlink', Path::new('app_crudit_author_unlink'));

        $this->assertSame([$link], DefaultRoleGenerator::brickActions(LinksConfig::new()->setActions([$link])));
        $sublist = SublistConfig::new('authors', $this->createCrud('AUTHOR'))->setActions([$unlink]);
        $this->assertSame([$unlink], DefaultRoleGenerator::brickActions($sublist));
    }

    public function testABrickWithoutActionHasNoBrickAction(): void
    {
        $this->assertSame([], DefaultRoleGenerator::brickActions(TemplateConfig::new()));
        $this->assertSame([], DefaultRoleGenerator::brickActions(HistoryConfig::new()));
    }

    public function testTheCrudOfASublistIsItsOwn(): void
    {
        $book = $this->createCrud('BOOK');
        $author = $this->createCrud('AUTHOR');

        $this->assertSame('AUTHOR', DefaultRoleGenerator::brickCrudName($book, SublistConfig::new('authors', $author)));
        $this->assertSame('BOOK', DefaultRoleGenerator::brickCrudName($book, LinksConfig::new()));
    }

    public function testApplyToBrickActionsUsesTheCrudOfTheBrick(): void
    {
        $unlink = ItemAction::new('action.author.unlink', Path::new('app_crudit_author_unlink'));
        $link = ListAction::new('action.book.import', Path::new('app_crudit_book_import'));
        $print = ListAction::new('action.book.print', Path::new('app_crudit_book_print'))->setIsBatch();
        $book = $this->createCrud('BOOK');

        DefaultRoleGenerator::applyToBrickActions(
            $book,
            SublistConfig::new('authors', $this->createCrud('AUTHOR'))->setActions([$unlink]),
        );
        $list = ListConfig::new()->setActions([$link])->setBatchActions([$print]);
        DefaultRoleGenerator::applyToBrickActions($book, $list);

        $this->assertSame('ROLE_AUTHOR_ACTION_UNLINK', $unlink->getRole());
        $this->assertSame('ROLE_BOOK_ACTION_IMPORT', $link->getRole());
        $this->assertSame('ROLE_BOOK_ACTIONBATCH_PRINT', $print->getRole());
    }

    private function createCrud(string $name): CrudConfigInterface
    {
        $crud = $this->createStub(CrudConfigInterface::class);
        $crud->method('getName')->willReturn($name);

        return $crud;
    }

    public function testAnActionWhoseRoleIsOnThePathGetsNoRole(): void
    {
        // Path::setRole() is deprecated but the templates require the role of the path and the role of the action
        $path = Path::new('app_crudit_book_copy');
        $path->setRole('ROLE_OLD_PATH'); // @phpstan-ignore method.deprecated
        $action = ItemAction::new('action.book.copy', $path);

        DefaultRoleGenerator::applyToActions('BOOK', [$action]);

        $this->assertNull($action->getRole());
    }

    public function testStandardActionsKeepTheirRole(): void
    {
        $edit = EditAction::new('action.edit', Path::new('app_crudit_book_edit'))->setRole('ROLE_BOOK_EDIT');

        DefaultRoleGenerator::applyToActions('BOOK', [$edit]);

        $this->assertSame('ROLE_BOOK_EDIT', $edit->getRole());
    }

    public function testMenuRole(): void
    {
        $this->assertSame('ROLE_MENU_SETTINGS', DefaultRoleGenerator::menu('menu-settings'));
        $this->assertSame('ROLE_MENU_FICHECLIENT', DefaultRoleGenerator::menu('fiche-client'));
        $this->assertSame('ROLE_MENU_MENU', DefaultRoleGenerator::menu('menu'));
        // the separator is required to strip the prefix
        $this->assertSame('ROLE_MENU_MENUISERIE', DefaultRoleGenerator::menu('menuiserie'));
        $this->assertSame('ROLE_MENU_MENUSADMIN', DefaultRoleGenerator::menu('menus_admin'));
        $this->assertSame('ROLE_BOOK_INDEX', DefaultRoleGenerator::route('BOOK', 'index'));
    }

    public function testApplyIsIdempotent(): void
    {
        $tabConfig = TabConfig::new()->adds('tab.infos', [TemplateConfig::new()]);

        DefaultRoleGenerator::applyToTabConfig('BOOK', $tabConfig);
        DefaultRoleGenerator::applyToTabConfig('OTHER', $tabConfig);

        $this->assertNull($tabConfig->getTabs()[0]->getRole());
        $this->assertSame('ROLE_BOOK_TEMPLATE_INFOS', $tabConfig->getTabs()[0]->getBricks()[0]->getRole());
    }
}
