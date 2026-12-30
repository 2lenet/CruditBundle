<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Exporter\ExportParams;
use Lle\CruditBundle\Exporter\Exporter;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Resolver\FieldResolver;
use Lle\CruditBundle\Resolver\ResourceResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The export does not give back a total hidden by the role of its field.
 */
class ExportTotalsTest extends TestCase
{
    public function testExportedTotalsIgnoreTheHiddenFields(): void
    {
        $amount = Field::new('amount');
        $margin = Field::new('margin')->setRole('ROLE_SECRET');
        $totalFields = [
            'amount' => ['type' => CrudConfigInterface::SUM, 'field' => $amount],
            'margin' => ['type' => CrudConfigInterface::SUM, 'field' => $margin],
        ];

        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('list')->willReturn([]);
        $datasource->method('count')->willReturn(0);
        $datasource->expects(self::once())
            ->method('getTotals')
            ->with(self::anything(), ['amount' => $totalFields['amount']])
            ->willReturn([1 => 10]);

        $config = $this->createStub(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($datasource);
        $config->method('getDatasourceParams')->willReturn(new DatasourceParams(10, 0, []));
        $config->method('getFields')->willReturn([$amount, $margin]);
        $config->method('getTotalFields')->willReturn($totalFields);
        $config->method('getExportParams')->willReturn(new ExportParams());

        $file = tempnam(sys_get_temp_dir(), 'export');
        $exporter = $this->createMock(Exporter::class);
        $exporter->method('getContentType')->willReturn('text/csv');
        $exporter->method('getFileExtension')->willReturn('.csv');
        $exporter->method('resolveActionsFormats')->willReturn(['csv']);
        $exporter->expects(self::once())
            ->method('export')
            ->with(self::anything(), 'csv', self::anything(), self::callback(
                fn (array $totals): bool => array_map(fn (array $t) => $t['field']->getField()->getName(), $totals) === ['amount']
            ))
            ->willReturn($file);

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(fn ($role) => $role === 'ROLE_ORDER_EXPORT');
        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(false);
        try {
            $controller->export(
                new Request(),
                $this->createStub(FilterState::class),
                $exporter,
                new ResourceResolver($this->createStub(FieldResolver::class), $security),
                $this->createStub(TranslatorInterface::class),
            );
        } finally {
            @unlink($file);
        }
    }

    /** Above the limit, refused before the rows are loaded: the dialog reads the message in the answer */
    public function testAnExportAboveTheLimitIsRefusedBeforeLoading(): void
    {
        $datasource = $this->createMock(DatasourceInterface::class);
        $datasource->method('count')->willReturn(11);
        $datasource->expects(self::never())->method('list');
        $config = $this->createStub(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($datasource);
        $config->method('getDatasourceParams')->willReturn(new DatasourceParams(10, 0, []));
        $config->method('getExportParams')->willReturn((new ExportParams())->setMaxRows(10));
        $exporter = $this->createMock(Exporter::class);
        $exporter->method('resolveActionsFormats')->willReturn(['csv']);
        $exporter->expects(self::never())->method('export');
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);
        $response = $controller->export(
            new Request(['download_token' => '0190a1b2-c3d4']),
            $this->createStub(FilterState::class),
            $exporter,
            $this->createStub(ResourceResolver::class),
            $translator,
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('<p data-crudit-export-error>crudit.flash.error.export_limit</p>', (string) $response->getContent());
    }
}
