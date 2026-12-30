<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Action\ActionResolver;
use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Brick\ShowBrick\ShowMode;
use Lle\CruditBundle\Builder\BrickBuilder;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * show, edit and delete check the role with the resource (a voter can grant one resource without the bare role).
 * For an unknown id, the bare role is checked: without it, the answer is the same 403 as for a refused resource.
 */
class ResourceAccessTest extends TestCase
{
    private AbstractDoctrineDatasource&MockObject $datasource;

    /** @var array<array{0: mixed, 1: mixed}> */
    private array $grantedChecks = [];

    private Session $session;

    protected function setUp(): void
    {
        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
        $this->session = new Session(new MockArraySessionStorage());
    }

    public static function actionProvider(): iterable
    {
        yield 'show' => ['show', 'ROLE_ORDER_SHOW'];
        yield 'edit' => ['edit', 'ROLE_ORDER_EDIT'];
        yield 'delete' => ['delete', 'ROLE_ORDER_DELETE'];
    }

    #[DataProvider('actionProvider')]
    public function testUnknownIdWithoutRoleIsDenied(string $action, string $role): void
    {
        try {
            $this->call($action, [], null);
            self::fail('An unknown id without the role should be denied');
        } catch (AccessDeniedException) {
        }

        self::assertSame([[$role, null]], $this->grantedChecks);
        self::assertSame([], $this->session->getFlashBag()->peekAll());
    }

    #[DataProvider('actionProvider')]
    public function testUnknownIdWithRoleRedirectsToTheList(string $action, string $role): void
    {
        $response = $this->call($action, [$role], null);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_crudit_order_index', $response->getTargetUrl());
        self::assertSame(['danger' => ['crudit.flash.error.resource_not_found']], $this->session->getFlashBag()->peekAll());
    }

    /**
     * Like the OwnUserVoter of an application: the voter grants this resource, the user has not the bare role.
     */
    #[DataProvider('actionProvider')]
    public function testVoterCanGrantTheResourceWithoutTheBareRole(string $action, string $role): void
    {
        $item = new \stdClass();

        $response = $this->call($action, [], $item, grantResource: true);

        // show and edit render the page (bricks and Twig are mocked), delete redirects to the list
        self::assertSame($action === 'delete' ? Response::HTTP_FOUND : Response::HTTP_OK, $response->getStatusCode());
        self::assertSame([[$role, $item]], $this->grantedChecks);
    }

    public function testDeleteWithTheVoterOnly(): void
    {
        $item = new \stdClass();
        $this->datasource->method('getIdentifier')->willReturn('1');
        $this->datasource->expects(self::once())->method('delete')->with('1');

        $response = $this->call('delete', [], $item, grantResource: true);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    #[DataProvider('actionProvider')]
    public function testVoterCanRefuseTheResource(string $action, string $role): void
    {
        $item = new \stdClass();

        try {
            $this->call($action, [$role], $item, refuseResource: true);
            self::fail('The voter should refuse the resource');
        } catch (AccessDeniedException) {
        }

        self::assertSame([[$role, $item]], $this->grantedChecks);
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
            self::fail('The voter should refuse the resource');
        } catch (AccessDeniedException) {
        }

        self::assertFalse($item->called);
    }

    public static function lockedProvider(): iterable
    {
        // Translated before the flash (it translates in "messages" only): the reason of the record in the domain of
        // the CRUD, as the button "Edit" and the edit in place, the message of Crudit without one
        yield 'false' => [false, 'crudit.flash.error.edit_locked@LleCruditBundle'];
        yield 'a reason' => ['order.locked_invoiced', 'order.locked_invoiced@orders'];
    }

    /**
     * canEdit() of the resource, as the button "Edit": the form is not opened by its address, the record says why.
     */
    #[DataProvider('lockedProvider')]
    public function testEditOfALockedResourceRedirectsToTheRecord(bool|string $canEdit, string $message): void
    {
        $response = $this->call('edit', ['ROLE_ORDER_EDIT', 'ROLE_ORDER_SHOW'], $this->lockedItem($canEdit));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_crudit_order_show', $response->getTargetUrl());
        self::assertSame(['danger' => [$message]], $this->session->getFlashBag()->peekAll());
    }

    /**
     * Without the right to see the record (ROLE_X_EDIT without ROLE_X_SHOW, a voter), the record would answer 403:
     * back to the list, with the reason.
     */
    public function testEditOfALockedResourceWithoutTheRecordRedirectsToTheList(): void
    {
        $response = $this->call('edit', ['ROLE_ORDER_EDIT'], $this->lockedItem('order.locked_invoiced'));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/app_crudit_order_index', $response->getTargetUrl());
        self::assertSame(['danger' => ['order.locked_invoiced@orders']], $this->session->getFlashBag()->peekAll());
    }

    private function lockedItem(bool|string $canEdit): object
    {
        return new class ($canEdit) {
            public function __construct(private bool|string $canEdit)
            {
            }

            public function canEdit(): bool|string
            {
                return $this->canEdit;
            }
        };
    }

    public function testEditOfAnEditableResourceIsOpened(): void
    {
        $item = new class {
            public function canEdit(): bool
            {
                return true;
            }
        };

        $response = $this->call('edit', ['ROLE_ORDER_EDIT'], $item);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame([], $this->session->getFlashBag()->peekAll());
    }

    public function testCanEditIsNotCalledWithoutTheRight(): void
    {
        $item = new class {
            public bool $called = false;

            public function canEdit(): bool
            {
                $this->called = true;

                return false;
            }
        };

        try {
            $this->call('edit', ['ROLE_ORDER_EDIT'], $item, refuseResource: true);
            self::fail('The voter should refuse the resource');
        } catch (AccessDeniedException) {
        }

        self::assertFalse($item->called);
    }

    /**
     * @param string[] $roles bare roles of the user
     */
    private function call(
        string $action,
        array $roles,
        ?object $resource,
        bool $refuseResource = false,
        bool $grantResource = false,
    ): Response {
        $this->datasource->method('get')->willReturn($resource);

        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getRootRoute')->willReturn('app_crudit_order');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getTranslationDomain')->willReturn('orders');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            function (mixed $attribute, mixed $subject = null) use ($roles, $refuseResource, $grantResource): bool {
                $this->grantedChecks[] = [$attribute, $subject];
                if ($subject !== null && $refuseResource) {
                    return false;
                }
                if ($subject !== null && $grantResource) {
                    return true;
                }

                return in_array($attribute, $roles, true);
            }
        );

        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(fn(string $route) => '/' . $route);

        // delete needs the CSRF token (POST)
        $request = new Request([], ['_token' => 'valid'], ['id' => '1', '_route' => 'app_crudit_order_' . $action]);
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $csrfTokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(
            fn(CsrfToken $token): bool => $token->getId() === 'crudit' && $token->getValue() === 'valid'
        );

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('router', $router);
        $container->set('request_stack', $requestStack);
        $container->set('security.csrf.token_manager', $csrfTokenManager);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id, array $parameters = [], ?string $domain = null) => $id . '@' . $domain);
        $container->set('translator', $translator);

        // show and edit build the bricks and render the page
        $brickBuilder = $this->createMock(BrickBuilder::class);
        $brickBuilder->method('build')->willReturn([]);
        $container->set(BrickBuilder::class, $brickBuilder);
        $container->set(ShowMode::class, new ShowMode($authorizationChecker, $this->createMock(ActionResolver::class), $requestStack));
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturn('');
        $container->set('twig', $twig);
        $brickResponseCollector = $this->createMock(BrickResponseCollector::class);
        $brickResponseCollector->method('handle')->willReturnArgument(1);
        $container->set(BrickResponseCollector::class, $brickResponseCollector);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        return match ($action) {
            'show' => $controller->show($request, '1'),
            'edit' => $controller->edit($request, '1'),
            'delete' => $controller->delete($request),
            default => throw new \LogicException('Unknown action ' . $action),
        };
    }
}
