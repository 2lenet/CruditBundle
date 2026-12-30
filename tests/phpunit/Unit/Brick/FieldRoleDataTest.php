<?php

namespace phpunit\Unit\Brick;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Gedmo\Loggable\Entity\LogEntry;
use Lle\CruditBundle\Action\PageActionsBuilder;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryFactory;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksFactory;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\ListBrick\ListFactory;
use Lle\CruditBundle\Brick\RuptureAwareTrait;
use Lle\CruditBundle\Brick\ShowBrick\ShowStatus;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\GroupedTotalsInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Resolver\FieldResolver;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Service\NavigationStack;
use Lle\CruditUiBundle\Format\Formatter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a field role hides on the screens is not given back by the history, the totals, the rupture sorts
 * and createdBy/updatedBy either. ROLE_GRANTED is granted, any other role is refused.
 */
class FieldRoleDataTest extends TestCase
{
    public function testResolverKeepsOnlyTheGrantedFields(): void
    {
        $resolver = $this->createResolver();
        $free = Field::new('free');
        $granted = Field::new('granted')->setRole('ROLE_GRANTED');
        $secret = Field::new('secret')->setRole('ROLE_SECRET');

        self::assertSame([$free, $granted], $resolver->filterFields([$free, $secret, $granted]));
        self::assertSame(['secret', 'cardSecret'], $resolver->getDeniedFieldNames([
            $free,
            $secret,
            'card' => [$granted, Field::new('cardSecret')->setRole('ROLE_SECRET')],
        ]));
        self::assertSame(
            ['free' => ['field' => $free], 'granted' => ['field' => $granted]],
            $resolver->filterTotalFields([
                'free' => ['field' => $free],
                'secret' => ['field' => $secret],
                'granted' => ['field' => $granted],
            ])
        );
    }

    public function testListComputesNothingFromAHiddenField(): void
    {
        $free = Field::new('amount');
        $secret = Field::new('margin')->setRole('ROLE_SECRET');
        $rupt = Field::new('level')->setRuptGroup(1)->setRole('ROLE_SECRET');

        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('count')->willReturn(0);
        $datasource->method('list')->willReturn([]);
        $datasource->expects(self::once())
            ->method('getTotals')
            ->with(self::anything(), ['amount' => ['type' => CrudConfigInterface::SUM, 'field' => $free]])
            ->willReturn([1 => 10]);

        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getTotalFields')->willReturn([
            'amount' => ['type' => CrudConfigInterface::SUM, 'field' => $free],
            'margin' => ['type' => CrudConfigInterface::SUM, 'field' => $secret],
        ]);
        $config = ListConfig::new()->setCrudConfig($crudConfig)->setDatasource($datasource)
            ->setDatasourceParams(new DatasourceParams(10, 0, []))
            ->addFields([$free, $secret, $rupt]);

        $factory = new class (
            $this->createResolver(),
            new RequestStack(),
            $this->createStub(FormFactoryInterface::class),
            new FieldRegistry([]),
            $this->createStub(TranslatorInterface::class),
        ) extends ListFactory {
            public function lines(ListConfig $config): array
            {
                return $this->getLines($config);
            }

            public function totals(ListConfig $config): array
            {
                return $this->getTotals($config);
            }

            /** @var string[] */
            public array $totalNames = [];

            protected function buildTotalFieldViews(array $totalFields, array $rawTotals): array
            {
                $this->totalNames = array_map('strval', array_keys($totalFields));

                return [];
            }
        };

        $factory->lines($config);
        self::assertSame([], $config->getDatasourceParams()->getSorts(), 'no sort on the hidden rupture field');
        $factory->totals($config);
        self::assertSame(['amount'], $factory->totalNames);
    }

    /** Who and when are in the header of the record (LinksFactory) */
    public function testTheHeaderHidesCreatedByWhenItsFieldIsHidden(): void
    {
        $item = new class {
            public function getCreatedAt(): \DateTime
            {
                return new \DateTime('2026-12-01');
            }

            public function getCreatedBy(): string
            {
                return 'alice';
            }

            public function getUpdatedBy(): string
            {
                return 'bob';
            }
        };
        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getFields')->willReturnCallback(
            fn (string $key) => $key === CrudConfigInterface::INDEX
                ? [Field::new('createdBy')->setRole('ROLE_SECRET'), Field::new('updatedBy')->setRole('ROLE_GRANTED')]
                : []
        );
        $requestStack = new RequestStack();
        $requestStack->push(new Request([], [], ['id' => 1]));
        $config = LinksConfig::new();
        $config->setCrudConfig($crudConfig)->setPageKey(CrudConfigInterface::SHOW);
        $factory = new LinksFactory(
            $this->createResolver(),
            $requestStack,
            $this->createStub(NavigationStack::class),
            $this->createStub(PageActionsBuilder::class),
            $this->createStub(ShowStatus::class),
        );
        $header = (fn (): array => $this->getRecordHeader($config, $item))->call($factory);
        $data = $header['meta'] ?? [];

        self::assertArrayNotHasKey('createdBy', $data);
        self::assertSame('bob', $data['updatedBy']);
    }

    public function testHistoryDropsTheHiddenProperties(): void
    {
        $item = new \stdClass();
        $log = new LogEntry();
        $log->setAction('update');
        $log->setObjectClass(\stdClass::class);
        $log->setLoggedAt();
        $log->setData(['name' => 'new', 'iban' => 'FR76']);
        $repository = new class ($log) extends EntityRepository {
            public function __construct(private readonly LogEntry $log)
            {
            }

            /** @return LogEntry[] */
            public function getLogEntries(object $item): array
            {
                return [$this->log];
            }
        };
        $metadata = $this->createStub(ClassMetadata::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('getClassMetadata')->willReturn($metadata);
        $datasource = $this->createStub(DatasourceInterface::class);
        $datasource->method('get')->willReturn($item);
        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getDatasource')->willReturn($datasource);
        $crudConfig->method('getFields')->willReturnCallback(
            fn (string $key) => $key === CrudConfigInterface::SHOW
                ? [Field::new('name'), Field::new('iban')->setRole('ROLE_SECRET')]
                : []
        );
        $config = HistoryConfig::new()->setCrudConfig($crudConfig)->setId('history');
        $requestStack = new RequestStack();
        $requestStack->push(new Request([], [], ['id' => 1]));

        $factory = new HistoryFactory(
            $this->createResolver(),
            $requestStack,
            $em,
            $this->createStub(ConfigProvider::class),
            $this->createStub(Formatter::class),
        );
        $history = $factory->buildView($config)->getData()['history'];

        self::assertSame(['name'], array_keys($history[0]['changes']));
    }

    public function testGroupedTotalsAreEmptyWhenTheRuptureFieldIsHidden(): void
    {
        $rupt = Field::new('level')->setRuptGroup(1)->withSubtotals()->setRole('ROLE_SECRET');
        $datasource = $this->createMock(GroupedDatasourceStub::class);
        $datasource->expects(self::never())->method('getGroupedTotals');
        $resolver = $this->createResolver();
        $totals = ['amount' => ['type' => CrudConfigInterface::SUM, 'field' => Field::new('amount')]];

        $brick = new class {
            use RuptureAwareTrait {
                computeGroupedTotals as public;
            }

            protected FieldRegistry $fieldRegistry;
            protected TranslatorInterface $translator;
        };

        self::assertSame([], $brick->computeGroupedTotals(
            $datasource,
            new DatasourceParams(10, 0, []),
            $resolver->filterTotalFields($totals),
            $resolver->filterFields([$rupt])
        ));
    }

    public function testNoGroupHeaderOnLevel2WhenLevel1IsHidden(): void
    {
        $resolver = $this->createResolver();
        $level1 = Field::new('client')->setRuptGroup(1)->setRole('ROLE_SECRET');
        $level2 = Field::new('status')->setRuptGroup(2);
        $fields = $resolver->filterFields([$level1, $level2]);
        $fieldRegistry = $this->createStub(FieldRegistry::class);
        $translator = $this->createStub(TranslatorInterface::class);

        $brick = new class ($fieldRegistry, $translator) {
            use RuptureAwareTrait {
                annotateRuptureBreaks as public;
            }

            public function __construct(protected FieldRegistry $fieldRegistry, protected TranslatorInterface $translator)
            {
            }
        };
        $line = new ResourceView('1', new \stdClass(), [new FieldView($fields[0], 'open')]);

        $lines = $brick->annotateRuptureBreaks([$line]);

        self::assertNull($lines[0]->getRuptGroup2());
    }

    private function createResolver(): ResourceResolver
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(fn (string $role) => $role === 'ROLE_GRANTED');

        return new ResourceResolver($this->createStub(FieldResolver::class), $security);
    }
}

interface GroupedDatasourceStub extends DatasourceInterface, GroupedTotalsInterface
{
}
