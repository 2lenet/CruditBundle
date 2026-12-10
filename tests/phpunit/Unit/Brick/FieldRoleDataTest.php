<?php

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryFactory;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\ListBrick\ListFactory;
use Lle\CruditBundle\Brick\ShowBrick\ShowConfig;
use Lle\CruditBundle\Brick\ShowBrick\ShowFactory;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Resolver\FieldResolver;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Gedmo\Loggable\Entity\LogEntry;
use Doctrine\ORM\Mapping\ClassMetadata;
use phpunit\Unit\Builder\BrickTestHelperTrait;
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
    use BrickTestHelperTrait;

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

    public function testShowHidesCreatedByWhenItsFieldIsHidden(): void
    {
        $item = new class {
            public function getCreatedBy(): string
            {
                return 'alice';
            }

            public function getUpdatedBy(): string
            {
                return 'bob';
            }
        };
        $datasource = $this->createStub(DatasourceInterface::class);
        $datasource->method('get')->willReturn($item);
        $crudConfig = $this->createStub(CrudConfigInterface::class);
        $crudConfig->method('getFields')->willReturnCallback(
            fn (string $key) => $key === CrudConfigInterface::INDEX
                ? [Field::new('createdBy')->setRole('ROLE_SECRET'), Field::new('updatedBy')->setRole('ROLE_GRANTED')]
                : []
        );
        $showConfig = ShowConfig::new()->setCrudConfig($crudConfig)->setDataSource($datasource)->setId('show');
        $requestStack = new RequestStack();
        $requestStack->push(new Request([], [], ['id' => 1]));
        $resolver = $this->createStub(ResourceResolver::class);
        $realResolver = $this->createResolver();
        $resolver->method('getDeniedFieldNames')->willReturnCallback($realResolver->getDeniedFieldNames(...));

        $data = (new ShowFactory($resolver, $requestStack))->buildView($showConfig)->getData();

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
        );
        $history = $factory->buildView($config)->getData()['history'];

        self::assertSame(['name'], array_keys($history[0]['data']));
    }

    private function createResolver(): ResourceResolver
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(fn (string $role) => $role === 'ROLE_GRANTED');

        return new ResourceResolver($this->createStub(FieldResolver::class), $security);
    }
}
