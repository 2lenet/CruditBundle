<?php

namespace phpunit\Unit\Datasource;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Filter\FilterState;
use PHPUnit\Framework\TestCase;

class ApplyOrdersTest extends TestCase
{
    private const SORT_FIELD = 'position';

    public function testSortableFieldListsNullPositionsLast(): void
    {
        $params = new DatasourceParams(sorts: [[self::SORT_FIELD, 'ASC'], ['name', 'ASC']]);
        $params->setSortableField(self::SORT_FIELD);

        $dql = $this->orderedDql($params);

        self::assertStringContainsString(
            'CASE WHEN root.position IS NULL THEN 1 ELSE 0 END AS HIDDEN',
            $dql
        );
        self::assertMatchesRegularExpression(
            '/ORDER BY (\w+) ASC, root\.position ASC, root\.name ASC$/',
            $dql
        );
    }

    public function testSortableFieldInDescendingOrderListsNullPositionsFirst(): void
    {
        $params = new DatasourceParams(sorts: [[self::SORT_FIELD, 'DESC']]);
        $params->setSortableField(self::SORT_FIELD);

        $dql = $this->orderedDql($params);

        self::assertMatchesRegularExpression('/ORDER BY (\w+) DESC, root\.position DESC$/', $dql);
    }

    public function testNotNullableSortableFieldKeepsAPlainOrderSoThatItsIndexCanBeUsed(): void
    {
        $params = new DatasourceParams(sorts: [[self::SORT_FIELD, 'ASC']]);
        $params->setSortableField(self::SORT_FIELD);

        $dql = $this->orderedDql($params, false);

        self::assertStringNotContainsString('CASE', $dql);
        self::assertStringEndsWith('ORDER BY root.position ASC', $dql);
    }

    public function testOtherFieldsKeepTheDatabaseNullOrder(): void
    {
        $params = new DatasourceParams(sorts: [['name', 'ASC']]);
        $params->setSortableField(self::SORT_FIELD);

        $dql = $this->orderedDql($params);

        self::assertStringNotContainsString('CASE', $dql);
        self::assertStringEndsWith('ORDER BY root.name ASC', $dql);
    }

    public function testListWithoutSortableFieldKeepsTheDatabaseNullOrder(): void
    {
        $params = new DatasourceParams(sorts: [[self::SORT_FIELD, 'ASC']]);

        $dql = $this->orderedDql($params);

        self::assertStringNotContainsString('CASE', $dql);
        self::assertStringEndsWith('ORDER BY root.position ASC', $dql);
    }

    private function orderedDql(DatasourceParams $params, bool $nullablePosition = true): string
    {
        $metadata = new ClassMetadata(\stdClass::class);
        $metadata->mapField(['fieldName' => self::SORT_FIELD, 'type' => 'integer', 'nullable' => $nullablePosition]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn($metadata);
        $filterState = $this->createMock(FilterState::class);

        $datasource = new class ($entityManager, $filterState) extends AbstractDoctrineDatasource {
            public function getClassName(): string
            {
                return \stdClass::class;
            }
        };

        $queryBuilder = (new QueryBuilder($entityManager))
            ->select('root')
            ->from(\stdClass::class, 'root');
        $datasource->applyOrders($queryBuilder, $params);

        return $queryBuilder->getDQL();
    }
}
