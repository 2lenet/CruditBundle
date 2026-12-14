<?php

declare(strict_types=1);

namespace phpunit\Unit\Filter\FilterType;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Lle\CruditBundle\Filter\FilterType\BooleanFilterType;
use PHPUnit\Framework\TestCase;

/**
 * A boolean has one condition (=). Data with another one (`neq`: the session of an older version, a default of the
 * project) are ignored: the query would say "No" while its chip says "Yes".
 */
class BooleanFilterTypeTest extends TestCase
{
    private function query(?array $data): QueryBuilder
    {
        $queryBuilder = (new QueryBuilder($this->createMock(EntityManagerInterface::class)))->select('e')->from('App\\Entity\\Visit', 'e');
        $filter = BooleanFilterType::new('urgent');
        $filter->setData($data);
        $filter->apply($queryBuilder);

        return $queryBuilder;
    }

    public function testYesIsApplied(): void
    {
        $queryBuilder = $this->query(['op' => 'eq', 'value' => 'true']);

        self::assertStringContainsString('e.urgent = :', (string) $queryBuilder->getDQL());
        $parameter = $queryBuilder->getParameters()->first();
        self::assertNotFalse($parameter);
        self::assertTrue($parameter->getValue());
    }

    public function testAConditionItDoesNotHaveIsIgnored(): void
    {
        $filter = BooleanFilterType::new('urgent');
        $filter->setData(['op' => 'neq', 'value' => 'true']);

        self::assertNull($filter->getData(), 'not applied, no chip');
        self::assertTrue($filter->hasUnknownOperator(['op' => 'neq']));
        self::assertFalse($filter->hasUnknownOperator(['op' => 'eq']));
        self::assertFalse($filter->hasUnknownOperator(['value' => 'true']), 'no condition: not refused here');

        $queryBuilder = $this->query(['op' => 'neq', 'value' => 'true']);
        self::assertStringNotContainsString('WHERE', (string) $queryBuilder->getDQL());
        self::assertCount(0, $queryBuilder->getParameters());
    }
}
