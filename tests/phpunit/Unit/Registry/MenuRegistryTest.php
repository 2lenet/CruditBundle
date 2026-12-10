<?php

declare(strict_types=1);

namespace phpunit\Unit\Registry;

use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\MenuProviderInterface;
use Lle\CruditBundle\Dto\Layout\ExternalLinkElement;
use Lle\CruditBundle\Dto\Layout\LinkElement;
use Lle\CruditBundle\Dto\Layout\TitleElement;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Registry\MenuRegistry;
use phpunit\Unit\Builder\BrickTestHelperTrait;
use PHPUnit\Framework\TestCase;

class MenuRegistryTest extends TestCase
{
    use BrickTestHelperTrait;

    private function createRegistry(array $entries, bool $withConfigs = true): MenuRegistry
    {
        $provider = new class ($entries) implements MenuProviderInterface {
            public function __construct(private readonly array $entries)
            {
            }

            public function getMenuEntry(): array
            {
                return $this->entries;
            }
        };
        $configProvider = $withConfigs
            ? new ConfigProvider([self::createCrudConfig($this->createStub(DatasourceInterface::class))])
            : null;

        return new MenuRegistry([$provider], $configProvider);
    }

    public function testALinkToACrudRouteRequiresTheRoleOfTheRoute(): void
    {
        $list = LinkElement::new('menu.books', Path::new('app_crudit_book_index'));
        $new = LinkElement::new('menu.new_book', Path::new('app_crudit_book_new'));

        $this->createRegistry([$list, $new])->getElements('');

        $this->assertSame('ROLE_BOOK_INDEX', $list->getRole());
        $this->assertSame('ROLE_BOOK_NEW', $new->getRole());
    }

    public function testAParentOfAMenuHasNoRoleOfItsOwn(): void
    {
        $parent = LinkElement::new('menu.library', null)->setId('menu-library');
        $child = LinkElement::new('menu.books', Path::new('app_crudit_book_index'))
            ->setId('menu-books')
            ->setParent('menu-library');

        $elements = $this->createRegistry([$parent, $child])->getElements('');

        $this->assertFalse($parent->hasRole());
        $this->assertSame('ROLE_BOOK_INDEX', $child->getRole());
        $this->assertSame([$parent], array_values($elements));
        $this->assertSame([$child], $parent->getChildren());
    }

    public function testALinkNestedWithAddRequiresARole(): void
    {
        $child = LinkElement::new('menu.books', Path::new('app_crudit_book_index'));
        $child->setId('menu-books');
        $parent = LinkElement::new('menu.library', null);
        $parent->setId('menu-library');
        $parent->add($child);

        $this->createRegistry([$parent])->getElements('');

        $this->assertFalse($parent->hasRole());
        $this->assertSame('ROLE_BOOK_INDEX', $child->getRole());
    }

    public function testAParentWithARouteKeepsARole(): void
    {
        $parent = LinkElement::new('menu.library', Path::new('home'))->setId('menu-library');
        $child = LinkElement::new('menu.books', Path::new('app_crudit_book_index'))
            ->setId('menu-books')
            ->setParent('menu-library');

        $this->createRegistry([$parent, $child])->getElements('');

        $this->assertSame('ROLE_MENU_LIBRARY', $parent->getRole());
    }

    public function testALinkOutsideACrudRequiresARoleNamedAfterItsId(): void
    {
        $home = LinkElement::new('menu.home', Path::new('home'));
        $external = ExternalLinkElement::new('menu.docs', 'https://example.com');
        // a route that only starts like a crud route, and a crud route outside the known contexts
        $other = LinkElement::new('menu.book_stats', Path::new('app_crudit_book_stats'));
        $booking = LinkElement::new('menu.booking', Path::new('app_crudit_booking_index'));

        $this->createRegistry([$home, $external, $other, $booking])->getElements('');

        $this->assertSame('ROLE_MENU_HOME', $home->getRole());
        $this->assertSame('ROLE_MENU_DOCS', $external->getRole());
        $this->assertSame('ROLE_MENU_BOOKSTATS', $other->getRole());
        $this->assertSame('ROLE_MENU_BOOKING', $booking->getRole());
    }

    public function testWithoutConfigProviderEveryLinkGetsARoleNamedAfterItsId(): void
    {
        $list = LinkElement::new('menu.books', Path::new('app_crudit_book_index'));

        $this->createRegistry([$list], false)->getElements('');

        $this->assertSame('ROLE_MENU_BOOKS', $list->getRole());
    }

    public function testARoleSetWithSetRoleIsKept(): void
    {
        $list = LinkElement::new('menu.books', Path::new('app_crudit_book_index'), null, 'ROLE_CUSTOM');

        $this->createRegistry([$list])->getElements('');

        $this->assertSame('ROLE_CUSTOM', $list->getRole());
    }

    public function testOtherElementsAreNotGivenARole(): void
    {
        $title = TitleElement::new('menu.title');

        $this->createRegistry([$title])->getElements('');

        $this->assertSame('ROLE_USER', $title->getRole());
    }
}
