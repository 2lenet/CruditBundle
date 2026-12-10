<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\Tab;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Brick\TemplateBrick\TemplateConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * The tabs of a record (lot 3.3.b): ids from the labels, unique, given or computed; the counter.
 */
class TabConfigTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labels(): iterable
    {
        yield 'the id of the 1.x' => ['tab.history', 'history'];
        yield 'accents and spaces' => ['Pièces jointes', 'pieces_jointes'];
        yield 'dots and capitals' => ['tab.Client.Contacts', 'client_contacts'];
        yield 'kept: - and _' => ['tab.sub-list_2', 'sub-list_2'];
        yield 'nothing left' => ['tab.!!!', 'tab'];
    }

    #[DataProvider('labels')]
    public function testTheIdOfALabel(string $label, string $id): void
    {
        self::assertSame($id, TabConfig::idOf($label));
    }

    public function testTheIdsAreUniqueAndCanBeGiven(): void
    {
        $config = TabConfig::new()
            ->add('tab.notes', TemplateConfig::new(['template' => 'notes.html.twig']))
            ->adds('Notes', [TemplateConfig::new(['template' => 'more.html.twig'])])
            ->add('tab.other', TemplateConfig::new(['template' => 'other.html.twig']), id: 'internal')
            ->addTab(Tab::new('tab.notes'));

        self::assertSame(['notes', 'notes_2', 'internal', 'notes_3'], array_map(fn (Tab $tab) => $tab->getId(), $config->getTabs()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function idsRefused(): iterable
    {
        yield 'a space' => ['parts list'];
        yield 'a dot' => ['parts.list'];
        yield 'an accent' => ['pièces'];
        yield 'empty' => [''];
    }

    #[DataProvider('idsRefused')]
    public function testAnIdGivenMustBeLettersDigitsAndDashes(string $id): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('The id "%s" of the tab "tab.parts"', $id));

        TabConfig::new()->add('tab.parts', TemplateConfig::new(['template' => 'parts.html.twig']), id: $id);
    }

    public function testAnIdGivenTwiceIsRefused(): void
    {
        // A link to the second tab would open the first one: refused, not renamed
        $config = TabConfig::new()->add('tab.parts', TemplateConfig::new(['template' => 'parts.html.twig']));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The id "parts" of the tab "tab.other" is already the one of another tab');

        $config->addTab(Tab::new('tab.other')->setId('parts'));
    }

    public function testTheFormsOfATabKnowTheirTabOnceAdded(): void
    {
        $form = FormConfig::new();
        $nested = FormConfig::new();
        $config = TabConfig::new()
            ->add('tab.notes', $form)
            ->addTab(Tab::new('tab.edit', [new class ($nested) extends TemplateConfig {
                public function __construct(private FormConfig $child)
                {
                    parent::__construct(['template' => 'parent.html.twig']);
                }

                public function getChildren(): array
                {
                    return [$this->child];
                }
            }]));

        self::assertCount(2, $config->getTabs());
        self::assertSame('notes', $form->getTab());
        self::assertSame('edit', $nested->getTab(), 'a form under a brick of the tab');
    }

    public function testTheTabsGivenToTheConstructorHaveTheirIds(): void
    {
        $config = TabConfig::new(['tabs' => [Tab::new('tab.parts'), Tab::new('tab.parts')]]);

        self::assertSame(['parts', 'parts_2'], array_map(fn (Tab $tab) => $tab->getId(), $config->getTabs()));
    }

    public function testATabInGetTabsHasItsRolesFromItsLabelNotFromTheKey(): void
    {
        $crud = new class extends AbstractCrudConfig {
            public function getFields(string $key): array
            {
                return [];
            }

            public function getRootRoute(): string
            {
                return 'app_crud';
            }

            public function getTabs(): array
            {
                return [
                    'tab.x' => Tab::new('tab.y', [TemplateConfig::new(['template' => 'y.html.twig'])]),
                    'tab.z' => TemplateConfig::new(['template' => 'z.html.twig']),
                ];
            }
        };
        $crud->setParameterBag(new ParameterBag(['lle_crudit.generate_default_role' => true]));

        $tabs = $crud->getTabConfig()?->getTabs() ?? [];

        self::assertSame(['y', 'z'], array_map(fn (Tab $tab) => $tab->getId(), $tabs));
        self::assertStringEndsWith('_TAB_Y', (string) $tabs[0]->getRole());
        self::assertStringEndsWith('_TEMPLATE_Y', (string) $tabs[0]->getBricks()[0]->getRole());
        self::assertStringEndsWith('_TAB_Z', (string) $tabs[1]->getRole());
    }

    public function testTheCounterIsComputedOnTheRecord(): void
    {
        $config = TabConfig::new()->add('tab.parts', TemplateConfig::new(['template' => 'parts.html.twig']), count: fn (\stdClass $record): int => \count($record->parts));
        $tab = $config->getTabs()[0];

        self::assertSame(3, $tab->getCount((object) ['parts' => [1, 2, 3]]));
        self::assertNull($tab->getCount(null), 'no record, no counter');
        self::assertNull(Tab::new('tab.none')->getCount((object) []), 'no counter set');
    }

    public function testTheFormOfASublistGoesUnderTheSublistOfItsProperty(): void
    {
        $sub = $this->createStub(CrudConfigInterface::class);
        $contacts = SublistConfig::new('client', $sub);
        $parts = SublistConfig::new('order', $sub);
        $form = FormConfig::new()->setSublist('order');
        $alone = FormConfig::new()->setSublist('supplier');
        TabConfig::new()->adds('tab.lines', [$contacts, $parts, $form, $alone]);

        self::assertSame('lines', $parts->getTab(), 'a sublist knows its tab: kept in its links');
        self::assertSame($form, $parts->getAddForm());
        self::assertNull($contacts->getAddForm());
        self::assertTrue($form->isUnderSublist());
        self::assertFalse($alone->isUnderSublist(), 'no sublist on its property: a brick of the tab, as in 1.x');
    }

    public function testTheBricksOfANestedTabConfigGoBackToTheOuterTab(): void
    {
        $sub = $this->createStub(CrudConfigInterface::class);
        $inner = SublistConfig::new('order', $sub);
        $innerForm = FormConfig::new();
        $nested = TabConfig::new()->adds('tab.parts', [$inner, $innerForm]);
        $outerForm = FormConfig::new()->setSublist('order');
        TabConfig::new()->adds('tab.lines', [$nested, $outerForm]);

        // one ?tab= in the address, read by both levels: the outer tab, else the outer tabs would open their first one
        self::assertSame('lines', $inner->getTab());
        self::assertSame('lines', $innerForm->getTab());
        self::assertSame('tab.parts', $inner->getTabLabel(), 'its title: the label of its own tab');
        self::assertNull($inner->getAddForm(), 'the outer form is not linked to a sublist of a nested tab: TabFactory would not render it there');
        self::assertFalse($outerForm->isUnderSublist(), 'a brick of its tab, as in 1.x');
    }

    public function testATabHasACounterOfItsOwnOnlyWhenSet(): void
    {
        self::assertFalse(Tab::new('tab.parts')->hasCount(), 'the counter of its first sublist then');
        self::assertTrue(Tab::new('tab.parts')->setCount(null)->hasCount(), 'setCount(null): no counter, as in lot 3.3.b');
        self::assertNull(Tab::new('tab.parts')->setCount(null)->getCount((object) []));
        self::assertTrue(Tab::new('tab.parts')->setCount(fn () => null)->hasCount());
        self::assertFalse(TabConfig::new()->adds('tab.parts', [])->getTabs()[0]->hasCount(), 'adds() without count: the counter of its first sublist');
    }
}
