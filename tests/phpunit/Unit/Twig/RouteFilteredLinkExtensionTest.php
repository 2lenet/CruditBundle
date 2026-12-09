<?php

namespace phpunit\Unit\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use Lle\CruditBundle\Twig\RouteFilteredLinkExtension;
use phpunit\Unit\DeprecationCaptureTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

class RouteFilteredLinkExtensionTest extends TestCase
{
    use DeprecationCaptureTrait;

    private EntityRepository&MockObject $repository;

    private string $idField = 'id';

    protected function setUp(): void
    {
        $this->repository = $this->createMock(EntityRepository::class);
    }

    public function testNonNumericValueGivesNoItem(): void
    {
        $this->repository->expects(self::never())->method('findBy');

        self::assertSame([], $this->createExtension()->getEntityIdsToTomselect('abc', \stdClass::class));
        self::assertSame([], $this->createExtension()->getEntityIdsToTomselect(['1'], \stdClass::class));
        self::assertSame([], $this->createExtension()->getEntityIdsToTomselect(null, \stdClass::class));
    }

    public function testIdsAreReadInOneQuery(): void
    {
        $this->repository->expects(self::once())->method('findBy')
            ->with(['id' => [2, 1]])
            ->willReturn([$this->createEntity(1, 'One'), $this->createEntity(2, 'Two')]);

        self::assertSame(
            [['id' => 2, 'text' => 'Two'], ['id' => 1, 'text' => 'One']],
            $this->createExtension()->getEntityIdsToTomselect('2, abc,1,2,-3,1.5', \stdClass::class),
        );
    }

    public function testUnknownIdIsIgnored(): void
    {
        $this->repository->method('findBy')->willReturn([$this->createEntity(1, 'One')]);

        self::assertSame(
            [['id' => 1, 'text' => 'One']],
            $this->createExtension()->getEntityIdsToTomselect('1,999', \stdClass::class),
        );
    }

    public function testIdsAreCapped(): void
    {
        $this->repository->expects(self::once())->method('findBy')
            ->with(['id' => range(1, EntityFilterType::MAX_IDS)])
            ->willReturn([]);

        $this->createExtension()->getEntityIdsToTomselect(implode(',', range(1, 150)), \stdClass::class);
    }

    public function testPrimaryKeyIsReadFromTheMetadata(): void
    {
        $this->idField = 'code';
        $this->repository->expects(self::once())->method('findBy')
            ->with(['code' => [7]])
            ->willReturn([$this->createEntity(7, 'Seven')]);

        self::assertSame(
            [['id' => 7, 'text' => 'Seven']],
            $this->createExtension()->getEntityIdsToTomselect('7', \stdClass::class),
        );
    }

    public function testEntityIdToTomselectIsDeprecated(): void
    {
        $deprecations = self::captureDeprecations(
            // @phpstan-ignore method.deprecated
            fn() => $this->createExtension()->getEntityIdToTomselect(1, \stdClass::class),
        );

        self::assertCount(1, $deprecations);
        self::assertStringContainsString('entity_ids_to_tomselect', $deprecations[0]);
    }

    private function createExtension(): RouteFilteredLinkExtension
    {
        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('getSingleIdentifierFieldName')->willReturn($this->idField);
        $metadata->method('getIdentifierValues')
            // @phpstan-ignore method.notFound (the entities of createEntity())
            ->willReturnCallback(fn(object $entity) => [$this->idField => $entity->getId()]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository);
        $entityManager->method('getClassMetadata')->willReturn($metadata);
        $entityManager->method('find')->willReturn($this->createEntity(1, 'One'));

        return new RouteFilteredLinkExtension($this->createMock(RouterInterface::class), $entityManager);
    }

    private function createEntity(int $id, string $label): object
    {
        return new class ($id, $label) {
            public function __construct(private int $id, private string $label)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function __toString(): string
            {
                return $this->label;
            }
        };
    }
}
