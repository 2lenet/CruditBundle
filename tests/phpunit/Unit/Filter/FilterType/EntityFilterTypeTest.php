<?php

namespace phpunit\Unit\Filter\FilterType;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Lle\CruditBundle\Contracts\FilterTypeInterface;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use PHPUnit\Framework\TestCase;

class EntityFilterTypeTest extends TestCase
{
    public function testDataRoute(): void
    {
        $filterType = EntityFilterType::new('test', 'App\\Entity\\Test');
        self::assertEquals('app_crudit_test_autocomplete', $filterType->getDataRoute());
    }

    public function testCustomRoute(): void
    {
        $dataRoute = 'lle_hermes_test_autocomplete';
        $filterType = EntityFilterType::new('test', 'App\\Entity\\Test', $dataRoute);
        self::assertEquals($dataRoute, $filterType->getDataRoute());
    }

    public function testSelectedIdsAreCapped(): void
    {
        $value = implode(',', array_merge(['1', ' 2', '1', ''], array_map('strval', range(3, EntityFilterType::MAX_IDS + 50))));

        self::assertSame(
            array_map('strval', range(1, EntityFilterType::MAX_IDS)),
            $this->applyFilter($value)->getParameter('_category')?->getValue(),
        );
    }

    /** The list with search shows every id chosen: all of them filter the list */
    public function testMoreThanAHundredIdsAreAllApplied(): void
    {
        $ids = array_map('strval', range(1, 150));

        self::assertSame($ids, $this->applyFilter(implode(',', $ids))->getParameter('_category')?->getValue());
    }

    public function testNonNumericIdsAreKept(): void
    {
        self::assertSame(
            ['a1b2', 'c3d4'],
            $this->applyFilter('a1b2,c3d4')->getParameter('_category')?->getValue(),
        );
    }

    private function applyFilter(string $value): QueryBuilder
    {
        $qb = (new QueryBuilder($this->createMock(EntityManagerInterface::class)))
            ->select('root')
            ->from('App\\Entity\\Product', 'root');

        EntityFilterType::new('category', 'App\\Entity\\Category')
            ->setData(['op' => FilterTypeInterface::OPERATOR_IN, 'value' => $value])
            ->apply($qb);

        return $qb;
    }
}
