<?php

namespace phpunit\Unit\Datasource;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Filter\FilterState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AbstractDoctrineDatasourceOrderByTest extends TestCase
{
    #[DataProvider('orderByProvider')]
    public function testOrderIsNormalized(string $column, ?string $order, string $expected): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn($this->createMock(ClassMetadata::class));

        $datasource = new class ($entityManager, $this->createMock(FilterState::class)) extends AbstractDoctrineDatasource {
            public function getClassName(): string
            {
                return 'App\\Entity\\Order';
            }

            public function orderBy(QueryBuilder $qb, string $column, ?string $order): void
            {
                $this->addOrderBy($qb, $column, $order);
            }
        };

        $qb = (new QueryBuilder($entityManager))->select('root')->from('App\\Entity\\Order', 'root');
        $datasource->orderBy($qb, $column, $order);

        self::assertSame([$expected], array_map('strval', $qb->getDQLPart('orderBy')));
    }

    public static function orderByProvider(): iterable
    {
        yield 'lower case order' => ['reference', 'desc', 'root.reference DESC'];
        yield 'no order' => ['reference', null, 'root.reference ASC'];
        yield 'invalid order' => ['reference', 'ASC, root.password', 'root.reference ASC'];
        yield 'expression' => ['LENGTH(root.reference)', 'asc', 'LENGTH(root.reference) ASC'];
    }
}
