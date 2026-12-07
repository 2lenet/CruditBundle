<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * show, edit and delete check the role before loading the resource (the response does not tell whether the id exists),
 * then the voter on the resource.
 */
class ResourceAccessTest extends TestCase
{
    private AbstractDoctrineDatasource&MockObject $datasource;

    /** @var array<array{0: mixed, 1: mixed}> */
    private array $grantedChecks = [];

    protected function setUp(): void
    {
        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
    }

    public static function actionProvider(): iterable
    {
        yield 'show' => ['show', 'ROLE_ORDER_SHOW'];
        yield 'edit' => ['edit', 'ROLE_ORDER_EDIT'];
        yield 'delete' => ['delete', 'ROLE_ORDER_DELETE'];
    }

    #[DataProvider('actionProvider')]
    public function testRoleIsCheckedBeforeLoading(string $action): void
    {
        $this->datasource->expects(self::never())->method('get');

        $this->expectException(AccessDeniedException::class);
        $this->call($action, [], new \stdClass());
    }

    #[DataProvider('actionProvider')]
    public function testUnknownIdWithoutRoleIsDeniedToo(string $action): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->call($action, [], null);
    }

    #[DataProvider('actionProvider')]
    public function testVoterIsCalledOnTheResource(string $action, string $role): void
    {
        $item = new \stdClass();

        try {
            $this->call($action, [$role], $item, refuseResource: true);
            self::fail('The voter should refuse the resource');
        } catch (AccessDeniedException) {
        }

        self::assertSame([[$role, null], [$role, $item]], $this->grantedChecks);
    }

    public function testCanDeleteIsNotCalledWithoutTheRight(): void
    {
        $item = new class {
            public bool $called = false;

            public function canDelete(): bool
            {
                $this->called = true;

                return true;
            }
        };
        $this->datasource->expects(self::never())->method('delete');

        try {
            $this->call('delete', ['ROLE_ORDER_DELETE'], $item, refuseResource: true);
        } catch (AccessDeniedException) {
        }

        self::assertFalse($item->called);
    }

    /**
     * @param string[] $roles
     */
    private function call(string $action, array $roles, ?object $resource, bool $refuseResource = false): void
    {
        $this->datasource->method('get')->willReturn($resource);

        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($this->datasource);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            function (mixed $attribute, mixed $subject = null) use ($roles, $refuseResource): bool {
                $this->grantedChecks[] = [$attribute, $subject];
                if ($subject !== null && $refuseResource) {
                    return false;
                }

                return in_array($attribute, $roles, true);
            }
        );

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

        $request = new Request([], [], ['id' => '1']);
        match ($action) {
            'show' => $controller->show($request, '1'),
            'edit' => $controller->edit($request, '1'),
            'delete' => $controller->delete($request),
            default => throw new \LogicException('Unknown action ' . $action),
        };
    }
}
