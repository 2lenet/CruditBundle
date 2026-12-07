<?php

namespace phpunit\Unit\Datasource;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToOneAssociationMapping;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Filter\FilterState;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AbstractDoctrineDatasourceFillFromDataTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;

    protected function setUp(): void
    {
        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->associationMappings = [
            'customer' => new ManyToOneAssociationMapping('customer', \stdClass::class, \stdClass::class),
        ];

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getClassMetadata')->willReturn($metadata);
        $this->entityManager->expects(self::never())->method('getReference');
    }

    public function testAssociationIsLoadedFromTheDatabase(): void
    {
        $customer = new \stdClass();
        $this->entityManager->expects(self::once())->method('find')
            ->with(\stdClass::class, '12')
            ->willReturn($customer);

        $order = new class {
            public ?object $customer = null;
        };
        $this->createDatasource()->fillFromData($order, ['customer' => '12']);

        self::assertSame($customer, $order->customer);
    }

    public function testUnknownOrFilteredAssociationIsRefused(): void
    {
        $this->entityManager->method('find')->willReturn(null);

        $order = new class {
            public ?object $customer = null;
        };

        $this->expectException(CruditException::class);
        $this->createDatasource()->fillFromData($order, ['customer' => '999']);
    }

    private function createDatasource(): AbstractDoctrineDatasource
    {
        return new class ($this->entityManager, $this->createMock(FilterState::class)) extends AbstractDoctrineDatasource {
            public function getClassName(): string
            {
                return 'App\\Entity\\Order';
            }
        };
    }
}
