<?php

namespace phpunit\Unit\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Lle\CruditBundle\Twig\RouteFilteredLinkExtension;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

class RouteFilteredLinkExtensionTest extends TestCase
{
    private EntityRepository&MockObject $repository;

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
            ->with(['id' => range(1, RouteFilteredLinkExtension::MAX_FILTER_IDS)])
            ->willReturn([]);

        $this->createExtension()->getEntityIdsToTomselect(implode(',', range(1, 150)), \stdClass::class);
    }

    private function createExtension(): RouteFilteredLinkExtension
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->repository);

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
