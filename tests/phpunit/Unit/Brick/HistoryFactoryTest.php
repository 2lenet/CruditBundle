<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\FieldMapping;
use Gedmo\Loggable\Entity\LogEntry;
use Gedmo\Loggable\Entity\Repository\LogEntryRepository;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryFactory;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditUiBundle\Format\Formatter;
use Lle\CruditUiBundle\Locale\RequestLocale;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\SupportStrategy\InstanceOfSupportStrategy;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;

/**
 * The values of the history are formatted by the Formatter of CruditUiBundle, as the date of the log entry
 * (`ui_datetime` in the template): same locale, same timezone. An entry has the value before each change: the last one
 * of the field in the previous log entries of the record.
 */
class HistoryFactoryTest extends TestCase
{
    private string $defaultLocale;

    protected function setUp(): void
    {
        $this->defaultLocale = \Locale::getDefault();
    }

    protected function tearDown(): void
    {
        // Request::setLocale() changes the default locale of PHP
        \Locale::setDefault($this->defaultLocale);
    }

    public function testDatesAndTimesFollowTheLocaleAndTheTimezoneOfTwig(): void
    {
        $utc = new \DateTimeZone('UTC');
        $values = $this->values([
            // a date alone keeps its day: at midnight in UTC, it would be the day before in New York
            'deliveryDate' => ['date', new \DateTime('2026-10-13 00:00', $utc)],
            'openingTime' => ['time', new \DateTime('1970-01-01 14:05', $utc)],
            'updatedAt' => ['datetime_immutable', new \DateTimeImmutable('2026-10-13 14:05', $utc)],
            'scannedAt' => [null, new \DateTimeImmutable('2026-10-13 14:05', $utc)],
        ]);

        // the spaces depend on the version of ICU: only the digits, their order and the half of the day are checked
        self::assertDigits(['10', '13', '2026'], $values['deliveryDate']);
        self::assertDigits(['2', '05', '00'], $values['openingTime']);
        self::assertStringContainsString('PM', $values['openingTime']);
        foreach (['updatedAt', 'scannedAt'] as $field) {
            self::assertDigits(['10', '13', '2026', '10', '05', '00'], $values[$field]);
            self::assertStringContainsString('AM', $values[$field]);
        }
    }

    public function testTheValueBeforeIsTheLastOneOfThePreviousEntries(): void
    {
        // Gedmo gives the most recent first
        $history = $this->history([
            $this->log(3, 'update', ['name' => 'Acme SA'], 'Karim'),
            $this->log(2, 'update', ['city' => 'Lille'], 'Claire'),
            $this->log(1, 'create', ['name' => 'Acme', 'city' => null], 'Claire'),
        ]);

        self::assertSame([3, 2, 1], array_column($history, 'id'));
        self::assertSame(['update', 'update', 'create'], array_column($history, 'action'));
        self::assertSame(['Karim', 'Claire', 'Claire'], array_column($history, 'author'));
        self::assertSame(['Acme', 'Acme SA'], self::change($history[0], 'name'));
        self::assertSame([null, 'Lille'], self::change($history[1], 'city'));
        self::assertSame([null, 'Acme'], self::change($history[2], 'name'));
        // empty at the creation: left out
        self::assertArrayNotHasKey('city', (array) $history[2]['changes']);
        self::assertSame([false, false, false], array_column($history, 'transition'));
        self::assertSame([false, false, false], array_column($history, 'other'));
    }

    public function testNumbersFollowTheLocaleAndANullBooleanIsEmpty(): void
    {
        $values = $this->values([
            'amount' => ['decimal', '1234.5'],
            'visits' => ['integer', 12345],
            'blocked' => ['boolean', null],
            'active' => ['boolean', false],
        ], ['amount' => 2]);

        self::assertSame('1,234.50', $values['amount']);
        self::assertSame('12,345', $values['visits']);
        // empty, as a field without value at the creation: left out
        self::assertArrayNotHasKey('blocked', $values);
        self::assertSame('crudit.boolean.no', $values['active']);
    }

    public function testAnEnumOfAnEntryWrittenByDbal3IsShownByItsValue(): void
    {
        // read back by unserialize(): the enum itself, where JSON gives its value
        $values = $this->values(['boundary' => ['string', \Random\IntervalBoundary::ClosedOpen]]);

        self::assertSame('ClosedOpen', $values['boundary']);
    }

    public function testAnEntryThatChangesTheMarkingOfAWorkflowIsATransition(): void
    {
        $registry = new Registry();
        $definition = new Definition(['planned', 'done'], [new Transition('finish', 'planned', 'done')]);
        $registry->addWorkflow(new Workflow($definition, new MethodMarkingStore(true, 'state'), name: 'visit'), new InstanceOfSupportStrategy(\stdClass::class));

        $history = $this->history([
            $this->log(2, 'update', ['state' => 'done', 'comment' => 'Ok'], 'Claire'),
            $this->log(1, 'update', ['comment' => 'To check'], 'Claire'),
        ], $registry);

        self::assertSame([true, false], array_column($history, 'transition'));
    }

    public function testTheEntriesOfTheOtherEntitiesAreMergedByDate(): void
    {
        $report = new class {
            public function getId(): int
            {
                return 7;
            }
        };
        $item = new class ($report) {
            public function __construct(private object $report)
            {
            }

            public function getReport(): object
            {
                return $this->report;
            }
        };
        $logsByObject = [
            spl_object_id($item) => [$this->log(1, 'create', ['name' => 'Acme'], 'Claire', '2026-10-12 09:00')],
            spl_object_id($report) => [$this->log(7, 'update', ['text' => 'Done'], 'Karim', '2026-10-13 09:00', $report::class)],
        ];
        $reportDatasource = $this->createMock(DatasourceInterface::class);
        $reportDatasource->method('get')->willReturn($report);

        $history = $this->history([], null, $item, ['otherEntities' => [['method' => 'getReport', 'datasource' => $reportDatasource]]], $logsByObject);

        self::assertSame([7, 1], array_column($history, 'id'));
        self::assertSame([true, false], array_column($history, 'other'));
        // the short name of its class
        self::assertSame(basename(str_replace('\\', '/', $report::class)), $history[0]['entity']);
    }

    public function testAtTheSameSecondTheLastWrittenComesFirst(): void
    {
        $report = new class {
            public function getId(): int
            {
                return 7;
            }
        };
        $item = new class ($report) {
            public function __construct(private object $report)
            {
            }

            public function getReport(): object
            {
                return $this->report;
            }
        };
        // the creation of the record, the creation of its report, then a change of the record: the same second
        $logsByObject = [
            spl_object_id($item) => [
                $this->log(3, 'update', ['name' => 'Acme SA'], 'Claire', '2026-10-13 09:00'),
                $this->log(1, 'create', ['name' => 'Acme'], 'Claire', '2026-10-13 09:00'),
            ],
            spl_object_id($report) => [$this->log(2, 'create', ['text' => 'Done'], 'Claire', '2026-10-13 09:00', $report::class)],
        ];
        $reportDatasource = $this->createMock(DatasourceInterface::class);
        $reportDatasource->method('get')->willReturn($report);

        $history = $this->history([], null, $item, ['otherEntities' => [['method' => 'getReport', 'datasource' => $reportDatasource]]], $logsByObject);

        self::assertSame([3, 2, 1], array_column($history, 'id'));
    }

    /**
     * @param array<string, mixed> $history
     *
     * @return array{mixed, mixed}
     */
    private static function change(array $history, string $property): array
    {
        /** @var array<string, array{before: ?array{value: mixed}, after: ?array{value: mixed}}> $changes */
        $changes = $history['changes'];

        return [$changes[$property]['before']['value'] ?? null, $changes[$property]['after']['value'] ?? null];
    }

    /**
     * @param 'create'|'remove'|'update' $action
     * @param array<string, mixed> $data
     * @param class-string $class
     */
    private function log(int $id, string $action, array $data, string $author, string $date = '2026-10-13 09:00', string $class = \stdClass::class): LogEntry
    {
        $log = new class ($id) extends LogEntry {
            public function __construct(private int $logId)
            {
            }

            public function getId(): int
            {
                return $this->logId;
            }
        };
        $log->setObjectClass($class);
        $log->setAction($action);
        $log->setData($data);
        $log->setUsername($author);
        $log->setLoggedAt();
        (new \ReflectionProperty(LogEntry::class, 'loggedAt'))->setValue($log, new \DateTime($date));

        return $log;
    }

    /**
     * Entries of the history of a record whose fields are all strings.
     *
     * @param list<LogEntry> $logs the log entries of the record
     * @param array<string, mixed> $options
     * @param array<int, list<LogEntry>> $logsByObject the log entries by object (spl_object_id), in place of $logs
     *
     * @return list<array<string, mixed>>
     */
    private function history(array $logs, ?Registry $registry = null, ?object $item = null, array $options = [], array $logsByObject = []): array
    {
        $item ??= new \stdClass();
        $request = new Request();
        $request->attributes->set('id', '1');
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $repository = $this->createMock(LogEntryRepository::class);
        $repository->method('getLogEntries')->willReturnCallback(static fn (object $object): array => [] === $logsByObject ? $logs : ($logsByObject[spl_object_id($object)] ?? []));
        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('getTypeOfField')->willReturn('string');
        $metadata->method('hasAssociation')->willReturn(false);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getClassMetadata')->willReturn($metadata);

        $factory = new HistoryFactory(
            $this->createMock(ResourceResolver::class),
            $requestStack,
            $em,
            $this->createMock(ConfigProvider::class),
            new Formatter(new RequestLocale($requestStack, 'en'), new Environment(new ArrayLoader())),
            $registry,
        );
        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('get')->willReturn($item);
        $config = $this->createMock(HistoryConfig::class);
        $config->method('getDatasource')->willReturn($datasource);
        $config->method('getOptions')->willReturn($options);

        /** @var array{history: list<array<string, mixed>>} $data */
        $data = $factory->buildView($config)->getData();

        return $data['history'];
    }

    /**
     * @param list<string> $numbers
     */
    private static function assertDigits(array $numbers, string $actual): void
    {
        preg_match_all('/\d+/', $actual, $matches);
        self::assertSame($numbers, $matches[0], $actual);
    }

    /**
     * Values of a log entry as the brick shows them, in English, Twig being in the timezone of New York.
     *
     * @param array<string, array{?string, mixed}> $fields type and value of each field
     * @param array<string, int> $scales scale of each decimal field
     *
     * @return array<string, mixed>
     */
    private function values(array $fields, array $scales = []): array
    {
        $request = new Request();
        $request->setLocale('en');
        $request->attributes->set('id', '1');
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $twig = new Environment(new ArrayLoader());
        $twig->getExtension(CoreExtension::class)->setTimezone('America/New_York');

        $log = new LogEntry();
        $log->setObjectClass(\stdClass::class);
        $log->setData(array_map(static fn (array $field): mixed => $field[1], $fields));

        $repository = $this->createMock(LogEntryRepository::class);
        $repository->method('getLogEntries')->willReturn([$log]);
        $metadata = $this->createMock(ClassMetadata::class);
        $metadata->method('getTypeOfField')->willReturnCallback(static fn (string $field): ?string => $fields[$field][0]);
        $metadata->method('getFieldMapping')->willReturnCallback(static fn (string $field): FieldMapping => FieldMapping::fromMappingArray(['fieldName' => $field, 'columnName' => $field, 'type' => 'decimal', 'scale' => $scales[$field] ?? null]));
        $metadata->method('hasAssociation')->willReturn(false);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getClassMetadata')->willReturn($metadata);

        $factory = new HistoryFactory(
            $this->createMock(ResourceResolver::class),
            $requestStack,
            $em,
            $this->createMock(ConfigProvider::class),
            new Formatter(new RequestLocale($requestStack, 'en'), $twig),
        );
        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('get')->willReturn(new \stdClass());
        $config = $this->createMock(HistoryConfig::class);
        $config->method('getDatasource')->willReturn($datasource);
        $config->method('getOptions')->willReturn([]);

        /** @var array{history: list<array{changes: array<string, array{after: array{value: mixed}}>}>} $data */
        $data = $factory->buildView($config)->getData();

        return array_map(static fn (array $change): mixed => $change['after']['value'], $data['history'][0]['changes']);
    }
}
