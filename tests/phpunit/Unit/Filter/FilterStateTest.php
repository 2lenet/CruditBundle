<?php

declare(strict_types=1);

namespace phpunit\Unit\Filter;

use Lle\CruditBundle\Datasource\AbstractFilterSet;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Filter\FilterType\BooleanFilterType;
use Lle\CruditBundle\Filter\FilterType\ChoiceFilterType;
use Lle\CruditBundle\Filter\FilterType\DateTimeFilterType;
use Lle\CruditBundle\Filter\FilterType\NumberFilterType;
use Lle\CruditBundle\Filter\FilterType\PeriodeFilterType;
use Lle\CruditBundle\Filter\FilterType\StringFilterType;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * What the form of the filters sends, and what the session keeps.
 */
class FilterStateTest extends TestCase
{
    private Session $session;

    private FilterState $state;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $set = new class () extends AbstractFilterSet {
            public function getId(): string
            {
                return 'client';
            }

            public function getFilters(): array
            {
                return [
                    StringFilterType::new('name'),
                    ChoiceFilterType::new('status', ['a' => 'a', 'b' => 'b', 'c' => 'c'], true)->setAdditionnalKeys(['items']),
                    NumberFilterType::new('amount'),
                    DateTimeFilterType::new('seen'),
                    PeriodeFilterType::new('planned'),
                ];
            }
        };
        $this->state = new FilterState([$set], $this->createMock(Security::class), new RequestStack());
    }

    /**
     * @return array<string, mixed>
     */
    private function data(string $id): array
    {
        return $this->state->getData('client', $id) ?? [];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function send(array $query): void
    {
        $request = Request::create('/clients/', 'GET', $query);
        $request->setSession($this->session);
        $this->state->handleRequest($request);
    }

    public function testAValueAndItsCondition(): void
    {
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => 'bob']);

        self::assertSame(['op' => 'contains', 'value' => 'bob'], $this->data('name'));
    }

    public function testADateTimeOfTheBarKeepsItsTimeInTheValue(): void
    {
        $this->send(['filter_client_seen_op' => 'eq', 'filter_client_seen_value' => '2026-11-05T10:30']);

        // `time` is an additional key: not sent, so emptied; the filter reads the time in the value.
        self::assertSame(['op' => 'eq', 'value' => '2026-11-05T10:30', 'time' => ''], $this->data('seen'));
    }

    public function testADateTimeOfALinkOfThe1xKeepsItsTime(): void
    {
        $this->send(['filter_client_seen_op' => 'eq', 'filter_client_seen_value' => '2026-11-05', 'filter_client_seen_time' => '10:30:00']);

        self::assertSame(['op' => 'eq', 'value' => '2026-11-05', 'time' => '10:30:00'], $this->data('seen'));
    }

    public function testAListIsJoinedWithCommas(): void
    {
        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => ['a', 'c']]);

        self::assertSame('a,c', $this->data('status')['value']);
    }

    public function testAConditionWithNoValueEmptiesTheFilter(): void
    {
        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => ['a']]);
        $this->send(['filter_client_status_op' => 'in']);

        self::assertSame('', $this->data('status')['value']);
    }

    public function testAFilterThatIsNotInTheFormIsLeftAlone(): void
    {
        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => ['a']]);
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => 'x']);

        self::assertSame('a', $this->data('status')['value']);
    }

    public function testAnUnknownConditionIsRefusedWithItsValue(): void
    {
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => 'bob']);
        $this->send(['filter_client_name_op' => 'drop table', 'filter_client_name_value' => 'eve']);

        self::assertSame(['op' => 'contains', 'value' => 'bob'], $this->data('name'));
    }

    public function testTheConditionsOfAProjectTypeAreAccepted(): void
    {
        $set = new class () extends AbstractFilterSet {
            public function getId(): string
            {
                return 'client';
            }

            public function getFilters(): array
            {
                return [new class ('year') extends StringFilterType {
                    public function getOperators(): array
                    {
                        return ['thisyear' => ['icon' => 'x']];
                    }
                }];
            }
        };
        $state = new FilterState([$set], $this->createMock(Security::class), new RequestStack());
        $request = Request::create('/', 'GET', ['filter_client_year_op' => 'thisyear', 'filter_client_year_value' => '1']);
        $request->setSession($this->session);
        $state->handleRequest($request);

        self::assertSame('thisyear', ((array) $state->getData('client', 'year'))['op'] ?? null);
    }

    public function testAValueOfAnotherShapeIsIgnored(): void
    {
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => 'bob']);
        $this->send(['filter_client_name_value' => ['a' => ['b' => 'c']], 'filter_client_amount_value' => [['x']]]);

        self::assertSame('bob', $this->data('name')['value']);
        self::assertArrayNotHasKey('value', $this->data('amount'));
    }

    public function testTheSizeOfAValueAndOfAListIsLimited(): void
    {
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => str_repeat('é', 5000)]);
        self::assertSame(1000, mb_strlen($this->data('name')['value']));

        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => range(1, 501)]);
        self::assertArrayNotHasKey('value', $this->data('status'), 'a list of 501 is refused');
    }

    public function testTheItemsOfTheAutocompleteAreDroppedWhenTheValueChanges(): void
    {
        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => 'a', 'filter_client_status_items' => '[{"id":"a"}]']);
        self::assertSame('[{"id":"a"}]', $this->data('status')['items'] ?? null);

        $this->send(['filter_client_status_op' => 'in', 'filter_client_status_value' => ['b']]);
        self::assertArrayNotHasKey('items', $this->data('status'));
    }

    public function testResetBringsTheDefaultsBack(): void
    {
        $this->send(['filter_client_name_op' => 'contains', 'filter_client_name_value' => 'bob']);
        $this->send(['client_reset' => '1']);

        self::assertArrayNotHasKey('value', $this->data('name'));
    }

    public function testTheNameOfAReadyMadePeriodIsKeptWithItsDates(): void
    {
        $this->send(['filter_client_planned_op' => 'interval', 'filter_client_planned_value' => '2026-11-01', 'filter_client_planned_to' => '2026-11-30', 'filter_client_planned_preset' => 'this_month']);

        self::assertSame(['op' => 'interval', 'value' => '2026-11-01', 'to' => '2026-11-30', 'preset' => 'this_month'], $this->data('planned'));
    }

    public function testAnUnknownPeriodNameIsDroppedAndTheDatesStay(): void
    {
        $this->send(['filter_client_planned_op' => 'interval', 'filter_client_planned_value' => '2026-11-01', 'filter_client_planned_to' => '2026-11-30', 'filter_client_planned_preset' => 'next_century']);

        self::assertSame(['op' => 'interval', 'value' => '2026-11-01', 'to' => '2026-11-30'], $this->data('planned'));
    }

    public function testAnEmptyPeriodNameMeansTheDatesWereTypedByHand(): void
    {
        $this->send(['filter_client_planned_op' => 'interval', 'filter_client_planned_value' => '2026-11-01', 'filter_client_planned_to' => '2026-11-30', 'filter_client_planned_preset' => 'this_month']);
        $this->send(['filter_client_planned_op' => 'interval', 'filter_client_planned_value' => '2026-11-02', 'filter_client_planned_to' => '2026-11-30', 'filter_client_planned_preset' => '']);

        self::assertArrayNotHasKey('preset', $this->data('planned'));
    }

    public function testNewDatesWithoutTheNameDropTheOldName(): void
    {
        $this->send(['filter_client_planned_op' => 'interval', 'filter_client_planned_value' => '2026-11-01', 'filter_client_planned_to' => '2026-11-30', 'filter_client_planned_preset' => 'this_month']);
        $this->send(['filter_client_planned_value' => '2026-10-01', 'filter_client_planned_to' => '2026-10-31']);

        self::assertSame(['op' => 'interval', 'value' => '2026-10-01', 'to' => '2026-10-31'], $this->data('planned'));
    }

    public function testDataWithAConditionTheFilterDoesNotHaveAreIgnoredAndLogged(): void
    {
        $set = new class () extends AbstractFilterSet {
            public function getId(): string
            {
                return 'visit';
            }

            public function getFilters(): array
            {
                return [BooleanFilterType::new('urgent')];
            }
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::stringContains('is ignored'),
            self::callback(static fn (array $context): bool => $context['filter'] === 'urgent' && $context['op'] === 'neq'),
        );
        $state = new FilterState([$set], $this->createMock(Security::class), new RequestStack(), $logger);
        // The session of an older version: "Urgent ≠ Yes"
        $state->setFilterdata(['visit' => ['urgent' => ['op' => 'neq', 'value' => 'true']]]);
        $filter = $set->getFilters()[0];

        $state->applyData('visit', $filter);

        self::assertNull($filter->getData());
    }
}
