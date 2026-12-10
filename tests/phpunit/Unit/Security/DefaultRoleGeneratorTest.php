<?php

declare(strict_types=1);

namespace phpunit\Unit\Security;

use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TemplateBrick\TemplateConfig;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Security\DefaultRoleGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DefaultRoleGeneratorTest extends TestCase
{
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
        $this->assertSame('ROLE_BOOK_TAB_INFOS', $tabs[0]->getRole());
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

    public function testBackToTheListRequiresTheRoleOfTheList(): void
    {
        $this->assertSame(
            'ROLE_BOOK_INDEX',
            DefaultRoleGenerator::action('BOOK', ItemAction::new('action.list', Path::new('app_crudit_book_index'))),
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
        $this->assertSame('ROLE_BOOK_INDEX', DefaultRoleGenerator::route('book', 'index'));
    }

    public function testApplyIsIdempotent(): void
    {
        $tabConfig = TabConfig::new()->adds('tab.infos', [TemplateConfig::new()]);

        DefaultRoleGenerator::applyToTabConfig('BOOK', $tabConfig);
        DefaultRoleGenerator::applyToTabConfig('OTHER', $tabConfig);

        $this->assertSame('ROLE_BOOK_TAB_INFOS', $tabConfig->getTabs()[0]->getRole());
        $this->assertSame('ROLE_BOOK_TEMPLATE_INFOS', $tabConfig->getTabs()[0]->getBricks()[0]->getRole());
    }
}
