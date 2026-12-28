<?php

namespace phpunit\Unit\Datasource;

use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Filter\FilterState;
use PHPUnit\Framework\TestCase;

class ApplySortTest extends TestCase
{
    private const SORT_FIELD = 'position';

    /** @var array<string, \stdClass> */
    private array $items = [];

    private int $transactions = 0;

    private bool $inTransaction = false;

    public function testUnfilteredListKeepsSamePositionsInNewOrder(): void
    {
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 2]);

        $this->datasource()->applySort(['c', 'a', 'b'], self::SORT_FIELD);

        self::assertSame(['c' => 0, 'a' => 1, 'b' => 2], $this->positions(['c', 'a', 'b']));
    }

    public function testFilteredReorderOnlyReusesVisiblePositions(): void
    {
        // a, b, c are hidden by a filter; only d, e, f are displayed and reordered.
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 2, 'd' => 3, 'e' => 4, 'f' => 5]);

        $this->datasource()->applySort(['f', 'd', 'e'], self::SORT_FIELD);

        self::assertSame(
            ['a' => 0, 'b' => 1, 'c' => 2, 'f' => 3, 'd' => 4, 'e' => 5],
            $this->positions(['a', 'b', 'c', 'f', 'd', 'e'])
        );
    }

    public function testSecondPageReorderStaysAfterFirstPage(): void
    {
        $this->givenItems(['a' => 10, 'b' => 20, 'c' => 30, 'd' => 40]);

        $this->datasource()->applySort(['d', 'c'], self::SORT_FIELD);

        self::assertSame(['a' => 10, 'b' => 20, 'd' => 30, 'c' => 40], $this->positions(['a', 'b', 'd', 'c']));
    }

    public function testNullPositionsAreNumberedFromZero(): void
    {
        $this->givenItems(['a' => null, 'b' => null, 'c' => null]);

        $this->datasource()->applySort(['b', 'c', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 0, 'c' => 1, 'a' => 2], $this->positions(['b', 'c', 'a']));
    }

    public function testDuplicatedPositionsBecomeDistinct(): void
    {
        $this->givenItems(['a' => 2, 'b' => 2, 'c' => 5]);

        $this->datasource()->applySort(['b', 'a', 'c'], self::SORT_FIELD);

        self::assertSame(['b' => 2, 'a' => 3, 'c' => 5], $this->positions(['b', 'a', 'c']));
    }

    public function testNullPositionsGoAfterNumberedOnes(): void
    {
        $this->givenItems(['a' => 3, 'b' => null, 'c' => 7]);

        $this->datasource()->applySort(['b', 'c', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 3, 'c' => 7, 'a' => 8], $this->positions(['b', 'c', 'a']));
    }

    public function testUnknownIdIsIgnored(): void
    {
        $this->givenItems(['a' => 0, 'b' => 1]);

        $this->datasource()->applySort(['b', 'missing', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 0, 'a' => 1], $this->positions(['b', 'a']));
    }

    public function testStringPositionsAreReadAsIntegers(): void
    {
        // A bigint hydrated by DBAL 3, a decimal or a getter may return the position as a string.
        $this->givenItems(['a' => '3', 'b' => '1']);

        $this->datasource()->applySort(['a', 'b'], self::SORT_FIELD);

        self::assertSame(['a' => 1, 'b' => 3], $this->positions(['a', 'b']));
    }

    public function testShiftedDuplicatePushesHiddenRowsDown(): void
    {
        $this->givenItems(['a' => 2, 'b' => 2, 'c' => 3]);

        $this->datasource()->applySort(['b', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 2, 'a' => 3, 'c' => 4], $this->positions(['b', 'a', 'c']));
    }

    public function testShiftedNullPositionPushesHiddenRowsDown(): void
    {
        $this->givenItems(['a' => 3, 'b' => null, 'c' => 7, 'd' => 8]);

        $this->datasource()->applySort(['b', 'c', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 3, 'c' => 7, 'a' => 8, 'd' => 9], $this->positions(['b', 'c', 'a', 'd']));
    }

    public function testNullPositionsWithoutNumberedRowsGoAfterHiddenRows(): void
    {
        // NULL positions are listed last: page 1 = a, b, c and page 2 = x, y, freshly created.
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 2, 'x' => null, 'y' => null]);

        $this->datasource()->applySort(['y', 'x'], self::SORT_FIELD);

        self::assertSame(
            ['a' => 0, 'b' => 1, 'c' => 2, 'y' => 3, 'x' => 4],
            $this->positions(['a', 'b', 'c', 'y', 'x'])
        );
    }

    public function testNullPositionsOnLastPageStayAfterPreviousPage(): void
    {
        // NULL positions are listed last: page 1 = a, b and page 2 = c, x, y.
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 2, 'x' => null, 'y' => null]);

        $this->datasource()->applySort(['x', 'c', 'y'], self::SORT_FIELD);

        self::assertSame(
            ['a' => 0, 'b' => 1, 'x' => 2, 'c' => 3, 'y' => 4],
            $this->positions(['a', 'b', 'x', 'c', 'y'])
        );
    }

    public function testDuplicateOnFirstPageStaysBeforeNextPage(): void
    {
        // Page 1 = a, b, c, d and page 2 = e, f, g.
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 1, 'd' => 2, 'e' => 3, 'f' => 4, 'g' => 5]);

        $this->datasource()->applySort(['a', 'c', 'b', 'd'], self::SORT_FIELD);

        self::assertSame(
            ['a' => 0, 'c' => 1, 'b' => 2, 'd' => 3, 'e' => 4, 'f' => 5, 'g' => 6],
            $this->positions(['a', 'c', 'b', 'd', 'e', 'f', 'g'])
        );
    }

    public function testShiftedDuplicateKeepsOrderWithInterleavedHiddenRow(): void
    {
        // h is hidden by a filter, between the displayed rows.
        $this->givenItems(['a' => 2, 'b' => 2, 'h' => 3, 'c' => 4]);

        $this->datasource()->applySort(['a', 'b', 'c'], self::SORT_FIELD);

        self::assertSame(['a' => 2, 'b' => 3, 'h' => 4, 'c' => 5], $this->positions(['a', 'b', 'h', 'c']));
    }

    public function testFreePositionIsUsedWithoutShiftingHiddenRows(): void
    {
        $this->givenItems(['a' => 2, 'b' => 2, 'c' => 5]);
        $datasource = $this->datasource();

        $datasource->applySort(['b', 'a'], self::SORT_FIELD);

        self::assertSame(['b' => 2, 'a' => 3, 'c' => 5], $this->positions(['b', 'a', 'c']));
        self::assertSame(0, $datasource->hiddenRowsShifts);
    }

    public function testHiddenRowsAreNotQueriedWhenNoShiftIsNeeded(): void
    {
        $this->givenItems(['a' => 0, 'b' => 1, 'c' => 2]);
        $datasource = $this->datasource();

        $datasource->applySort(['b', 'a'], self::SORT_FIELD);

        self::assertSame(0, $datasource->hiddenRowsQueries);
    }

    public function testDuplicatedIdIsSortedOnce(): void
    {
        $this->givenItems(['a' => 0, 'b' => 1]);

        $this->datasource()->applySort(['b', 'a', 'b'], self::SORT_FIELD);

        self::assertSame(['b' => 0, 'a' => 1], $this->positions(['b', 'a']));
    }

    public function testSortIsAppliedInOneTransaction(): void
    {
        $this->givenItems(['a' => 2, 'b' => 2, 'c' => 3]);
        $datasource = $this->datasource();

        $datasource->applySort(['b', 'a'], self::SORT_FIELD);

        self::assertSame(1, $this->transactions);
        self::assertSame(1, $datasource->hiddenRowsShifts);
        self::assertSame(1, $datasource->hiddenRowsShiftsInTransaction);
    }

    /** @param array<string, int|string|null> $positions */
    private function givenItems(array $positions): void
    {
        foreach ($positions as $id => $position) {
            $item = new \stdClass();
            $item->position = $position;
            $this->items[$id] = $item;
        }
    }

    /**
     * @param string[] $ids
     *
     * @return array<string, int|null>
     */
    private function positions(array $ids): array
    {
        $positions = [];
        foreach ($ids as $id) {
            $positions[$id] = $this->items[$id]->position;
        }

        return $positions;
    }

    /** @return AbstractDoctrineDatasource&object{hiddenRowsQueries: int, hiddenRowsShifts: int, hiddenRowsShiftsInTransaction: int} */
    private function datasource(): AbstractDoctrineDatasource
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            function (callable $operation) use ($entityManager): mixed {
                ++$this->transactions;
                $this->inTransaction = true;
                $result = $operation($entityManager);
                // As the real EntityManager does (ORM 2.10+ and 3): flush() before commit.
                $entityManager->flush();
                $this->inTransaction = false;

                return $result;
            }
        );
        $entityManager->expects(self::once())->method('flush')->willReturnCallback(
            fn () => self::assertTrue($this->inTransaction, 'flush() must run inside the transaction.')
        );
        $inTransaction = fn (): bool => $this->inTransaction;

        $filterState = $this->createMock(FilterState::class);

        return new class ($entityManager, $filterState, $this->items, $inTransaction) extends AbstractDoctrineDatasource {
            public int $hiddenRowsQueries = 0;

            public int $hiddenRowsShifts = 0;

            public int $hiddenRowsShiftsInTransaction = 0;

            /** @param array<string, \stdClass> $items */
            public function __construct(
                EntityManagerInterface $entityManager,
                FilterState $filterState,
                private array $items,
                private \Closure $inTransaction,
            ) {
                parent::__construct($entityManager, $filterState);
            }

            public function getClassName(): string
            {
                return \stdClass::class;
            }

            public function get($id): ?object
            {
                return $this->items[$id] ?? null;
            }

            protected function isPositionHeldByHiddenRow(array $ids, string $sortField, int $position): bool
            {
                ++$this->hiddenRowsQueries;

                foreach ($this->hiddenItems($ids) as $item) {
                    if ($item->$sortField !== null && (int) $item->$sortField === $position) {
                        return true;
                    }
                }

                return false;
            }

            protected function shiftHiddenPositionsFrom(array $ids, string $sortField, int $position): void
            {
                ++$this->hiddenRowsShifts;
                if (($this->inTransaction)()) {
                    ++$this->hiddenRowsShiftsInTransaction;
                }

                foreach ($this->hiddenItems($ids) as $item) {
                    if ($item->$sortField !== null && (int) $item->$sortField >= $position) {
                        $item->$sortField = (int) $item->$sortField + 1;
                    }
                }
            }

            protected function getPositionAfterHiddenRows(array $ids, string $sortField): int
            {
                ++$this->hiddenRowsQueries;

                $positions = array_map(
                    static fn (\stdClass $item): int => (int) $item->$sortField,
                    array_filter(
                        $this->hiddenItems($ids),
                        static fn (\stdClass $item): bool => $item->$sortField !== null
                    )
                );

                return $positions === [] ? 0 : max($positions) + 1;
            }

            /**
             * @param array<int, int|string> $ids
             *
             * @return \stdClass[]
             */
            private function hiddenItems(array $ids): array
            {
                return array_filter(
                    $this->items,
                    static fn (string $id): bool => !in_array($id, $ids, true),
                    ARRAY_FILTER_USE_KEY
                );
            }
        };
    }
}
