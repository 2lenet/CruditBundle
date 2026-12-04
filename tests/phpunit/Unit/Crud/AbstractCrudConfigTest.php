<?php

namespace phpunit\Unit\Crud;

use Lle\CruditBundle\Brick\ShowBrick\ShowConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use Lle\CruditBundle\Datasource\SortProperty;
use Lle\CruditBundle\Dto\Field\Field;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class AbstractCrudConfigTest extends TestCase
{
    public function testEipFieldsOfFieldsKeys(): void
    {
        $config = new EipCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            CrudConfigInterface::INDEX => [
                Field::new('label')->setEditable('app_crudit_order_editdata'),
                Field::new('reference'),
            ],
            CrudConfigInterface::SHOW => [
                'group' => [Field::new('comment')->setEditInPlace(true)],
            ],
            'SUBLIST' => [Field::new('quantity')->setEditInPlace(true)],
        ]);

        self::assertSame(['comment', 'label'], $this->getNames($config->getEipFields()));
    }

    public function testEipFieldsOfAdditionalFieldsKeys(): void
    {
        $config = new EipAdditionalKeysCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            'SUBLIST' => [Field::new('quantity')->setEditInPlace(true)],
        ]);

        self::assertSame(['quantity'], $this->getNames($config->getEipFields()));
    }

    public function testEipFieldsOfTabs(): void
    {
        $lineConfig = new EipCrudConfig($this->createDatasource('App\\Entity\\OrderLine'), []);

        $config = new EipCrudConfig($this->createDatasource('App\\Entity\\Order'), [], [
            'tab.detail' => ShowConfig::new()->addFields([Field::new('status')->setEditInPlace(true)]),
            'tab.lines' => SublistConfig::new('order', $lineConfig)
                ->setFields([Field::new('price')->setEditable('app_crudit_orderline_editdata')]),
        ]);

        self::assertSame(['status'], $this->getNames($config->getEipFields()));
    }

    #[DataProvider('sortProvider')]
    public function testSortOfTheRequest(array $query, array $expectedSorts): void
    {
        $config = new EipCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            CrudConfigInterface::INDEX => [
                Field::new('reference'),
                Field::new('customer', null, ['sortProperty' => 'customer.name']),
                Field::new('total')->setSortable(false),
            ],
        ]);

        $params = $config->getDatasourceParams($this->createRequest($query));

        self::assertSame($expectedSorts, $params->getSorts());
    }

    public static function sortProvider(): iterable
    {
        $default = [['reference', 'ASC']];

        yield 'sortable field' => [['eip_sort' => 'reference', 'eip_sort_order' => 'desc'], [['reference', 'DESC']]];
        yield 'sortProperty' => [['eip_sort' => 'customer.name'], [['customer.name', null]]];
        yield 'invalid order (dropped)' => [['eip_sort' => 'reference', 'eip_sort_order' => 'ASC, id'], [['reference', null]]];
        yield 'name of a field with a sortProperty (sublist link)' => [['eip_sort' => 'customer'], [['customer', null]]];
        yield 'not sortable field' => [['eip_sort' => 'total'], $default];
        yield 'hidden property' => [['eip_sort' => 'password'], $default];
        yield 'property of a joined entity' => [['eip_sort' => 'customer.password'], $default];
        yield 'DQL' => [['eip_sort' => 'LENGTH(customer.password)'], $default];
    }

    public function testSortOfTheRequestWithTheSortablePropertiesOfASublist(): void
    {
        $config = new EipCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            CrudConfigInterface::INDEX => [Field::new('reference')],
        ]);
        $sortableProperties = SortProperty::sortablePropertiesOf([Field::new('quantity')]);

        $sublistParams = $config->getDatasourceParams(
            $this->createRequest(['eip_sort' => 'quantity']),
            'sublist',
            $sortableProperties
        );
        $refusedParams = $config->getDatasourceParams(
            $this->createRequest(['eip_sort' => 'reference']),
            'sublist',
            $sortableProperties
        );

        self::assertSame([['quantity', null]], $sublistParams->getSorts());
        self::assertSame([['reference', 'ASC']], $refusedParams->getSorts());
    }

    public function testFieldsAreNotBuiltWithoutASortInTheRequest(): void
    {
        $config = new CountingCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            CrudConfigInterface::INDEX => [Field::new('reference')],
        ]);

        $config->getDatasourceParams($this->createRequest([]));
        $config->getDatasourceParams($this->createRequest(['counting_sort' => 'LENGTH(reference)']));
        self::assertSame(0, $config->getFieldsCalls);

        $config->getDatasourceParams($this->createRequest(['counting_sort' => 'reference']));
        self::assertSame(1, $config->getFieldsCalls);
    }

    public function testAnOverrideOfTheDeprecatedNormalizeSortOrderIsStillCalled(): void
    {
        $config = new LegacyOrderCrudConfig($this->createDatasource('App\\Entity\\Order'), [
            CrudConfigInterface::INDEX => [Field::new('reference')],
        ]);

        $params = $config->getDatasourceParams(
            $this->createRequest(['legacyorder_sort' => 'reference', 'legacyorder_sort_order' => 'asc'])
        );

        self::assertSame([['reference', 'DESC']], $params->getSorts());
    }

    private function createRequest(array $query): Request
    {
        $request = new Request($query);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function createDatasource(string $className): DatasourceInterface
    {
        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('getClassName')->willReturn($className);

        return $datasource;
    }

    /**
     * @param Field[] $fields
     * @return string[]
     */
    private function getNames(array $fields): array
    {
        $names = array_values(array_unique(array_map(fn(Field $field) => $field->getName(), $fields)));
        sort($names);

        return $names;
    }
}

class EipCrudConfig extends AbstractCrudConfig
{
    public function __construct(
        DatasourceInterface $datasource,
        private array $fieldsByKey,
        private array $tabs = [],
    ) {
        $this->datasource = $datasource;
        $this->setParameterBag(new ParameterBag(['lle_crudit.generate_default_role' => false]));
    }

    public function getFields(string $key): array
    {
        return $this->fieldsByKey[$key] ?? [];
    }

    public function getTabs(): array
    {
        return $this->tabs;
    }

    public function getRootRoute(): ?string
    {
        return 'app_crudit_order';
    }
}

class EipAdditionalKeysCrudConfig extends EipCrudConfig
{
    public const ADDITIONAL_FIELDS_KEYS = ['SUBLIST'];
}

class CountingCrudConfig extends EipCrudConfig
{
    public int $getFieldsCalls = 0;

    public function getFields(string $key): array
    {
        $this->getFieldsCalls++;

        return parent::getFields($key);
    }

    public function getDefaultSort(): array
    {
        return [['reference', 'ASC']];
    }
}

class LegacyOrderCrudConfig extends EipCrudConfig
{
    protected function normalizeSortOrder(?string $sortOrder): ?string
    {
        return 'DESC';
    }
}
