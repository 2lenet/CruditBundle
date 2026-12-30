<?php

namespace phpunit\Unit\Datasource;

use Lle\CruditBundle\Datasource\SortProperty;
use Lle\CruditBundle\Dto\Field\Field;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SortPropertyTest extends TestCase
{
    #[DataProvider('orderProvider')]
    public function testNormalizeOrder(?string $order, ?string $expected): void
    {
        self::assertSame($expected, SortProperty::normalizeOrder($order));
    }

    public static function orderProvider(): iterable
    {
        yield 'lower case' => ['asc', 'ASC'];
        yield 'mixed case' => ['Desc', 'DESC'];
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
        yield 'unknown' => ['up', null];
        yield 'injection' => ['ASC, (SELECT 1)', null];
    }

    public function testSortablePropertiesOfFields(): void
    {
        self::assertSame(
            ['reference', 'customer', 'customer.name'],
            SortProperty::sortablePropertiesOf([
                Field::new('reference'),
                Field::new('customer', null, ['sortProperty' => 'customer.name']),
                Field::new('total')->setSortable(false),
                'group' => [Field::new('comment')],
            ])
        );
    }

    public function testSortableFieldOfTheDragAndDropIsSortable(): void
    {
        self::assertSame(
            ['reference', 'position'],
            SortProperty::sortablePropertiesOf([Field::new('reference')], 'position')
        );
    }
}
