<?php

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bricks pass the sortable properties of their own fields, not those of the INDEX.
 */
class SortablePropertiesOfBricksTest extends TestCase
{
    public function testListPassesTheSortablePropertiesOfItsFields(): void
    {
        $request = new Request();
        $crudConfig = $this->createMock(CrudConfigInterface::class);
        $crudConfig->method('getSortableField')->willReturn('position');
        $crudConfig->expects(self::once())
            ->method('getDatasourceParams')
            ->with($request, null, ['reference', 'customer', 'customer.name', 'position'])
            ->willReturn(new DatasourceParams(10, 0, []));

        ListConfig::new()
            ->setCrudConfig($crudConfig)
            ->addFields([
                Field::new('reference'),
                Field::new('customer', null, ['sortProperty' => 'customer.name']),
                Field::new('total')->setSortable(false),
            ])
            ->getConfig($request);
    }

    public function testSublistPassesTheSortablePropertiesOfItsFields(): void
    {
        $request = new Request([], [], ['id' => 12]);
        $crudConfig = $this->createMock(CrudConfigInterface::class);
        $crudConfig->method('getDatasourceParamsKey')->willReturn('crudit_datasourceparams_order');

        $subCrudConfig = $this->createMock(CrudConfigInterface::class);
        $subCrudConfig->method('getName')->willReturn('ORDERLINE');
        $subCrudConfig->expects(self::once())
            ->method('getDatasourceParams')
            ->with($request, 'crudit_datasourceparams_order_sublist_ORDERLINE12', ['quantity'])
            ->willReturn(new DatasourceParams(10, 0, []));

        $sublist = SublistConfig::new('order', $subCrudConfig)
            ->setFields([Field::new('quantity'), Field::new('price')->setSortable(false)]);
        $sublist->setCrudConfig($crudConfig);
        $sublist->getConfig($request);
    }
}
