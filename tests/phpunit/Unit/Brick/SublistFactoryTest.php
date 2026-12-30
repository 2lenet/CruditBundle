<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistFactory;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use Lle\CruditBundle\Filter\FilterType\StringFilterType;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Resolver\ResourceResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The link of a sublist to the list filtered on the record (setListLink(), lot 3.3.c), and its form shown open again
 * after an add.
 */
class SublistFactoryTest extends TestCase
{
    public function testTheLinkToTheListFilteredOnTheRecord(): void
    {
        $sublist = SublistConfig::new('client', $this->crud([EntityFilterType::new('client', \stdClass::class)]))->setListLink();

        $url = $this->call('getListUrl', $sublist, $this->record());

        self::assertSame('app_crudit_intervention_index?filter_intervention_client_op=in&filter_intervention_client_value=7&intervention_offset=0', $url);
    }

    public function testAFilterMissingFromTheFiltersetIsAnError(): void
    {
        $sublist = SublistConfig::new('client', $this->crud([]))->setListLink('missing');

        $this->expectException(CruditException::class);
        $this->expectExceptionMessageMatches('/"missing".*not found/');
        $this->call('getListUrl', $sublist, $this->record());
    }

    public function testAFilterThatIsNotOfAnEntityIsAnError(): void
    {
        $sublist = SublistConfig::new('client', $this->crud([StringFilterType::new('client')]))->setListLink();

        $this->expectException(CruditException::class);
        $this->expectExceptionMessageMatches('/StringFilterType given/');
        $this->call('getListUrl', $sublist, $this->record());
    }

    public function testTheFormIsOpenAgainOnlyInTheTabOfTheAdd(): void
    {
        $sublist = SublistConfig::new('client', $this->crud([]))->setTab('planning');

        self::assertTrue($this->call('isAdded', $sublist, Request::create('/client/show/7?tab=planning&crudit_add=client')));
        self::assertFalse($this->call('isAdded', $sublist, Request::create('/client/show/7?tab=other&crudit_add=client')), 'the same property in another tab');
        self::assertFalse($this->call('isAdded', $sublist, Request::create('/client/show/7?tab=planning&crudit_add=referrer')));
        self::assertFalse($this->call('isAdded', $sublist, Request::create('/client/show/7?tab=planning')));
    }

    public function testTheFieldsKnowTheCrudThatDeclaresTheSublist(): void
    {
        $parent = $this->crud([]);
        $sublist = SublistConfig::new('client', $this->crud([]))->setFields([Field::new('reference')]);
        $sublist->setCrudConfig($parent);

        $fields = $this->call('getFields', $sublist, $this->record());

        self::assertSame($parent::class, $fields[0]->getSublistOwner());
    }

    private function record(): Request
    {
        $request = Request::create('/client/show/7');
        $request->attributes->set('id', 7);

        return $request;
    }

    /** @param list<object> $filters */
    private function crud(array $filters): CrudConfigInterface
    {
        $filterset = $this->createStub(FilterSetInterface::class);
        $filterset->method('getFilters')->willReturn($filters);
        $filterset->method('getId')->willReturn('intervention');
        $crud = $this->createStub(CrudConfigInterface::class);
        $crud->method('getFilterset')->willReturn($filterset);
        $crud->method('getName')->willReturn('INTERVENTION');
        $crud->method('getRootRoute')->willReturn('app_crudit_intervention');

        return $crud;
    }

    private function call(string $method, SublistConfig $sublist, Request $request): mixed
    {
        $requests = new RequestStack();
        $requests->push($request);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $params): string => $route . '?' . http_build_query($params));
        $granted = $this->createStub(AuthorizationCheckerInterface::class);
        $granted->method('isGranted')->willReturn(true);
        $factory = new SublistFactory(
            $this->createStub(ResourceResolver::class),
            $requests,
            new FieldRegistry([]),
            $this->createStub(TranslatorInterface::class),
            $urls,
            $granted,
        );

        return (new \ReflectionMethod($factory, $method))->invoke($factory, $sublist);
    }
}
