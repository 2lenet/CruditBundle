<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Routing\AutocompleteAccessRouter;
use Symfony\Component\HttpFoundation\RequestStack;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class AutocompleteTest extends TestCase
{
    private const string ROUTE = 'app_crudit_client_autocomplete';

    private AbstractDoctrineDatasource&MockObject $datasource;

    private ?DatasourceParams $params = null;

    private ?string $query = null;

    protected function setUp(): void
    {
        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
        $this->datasource->method('autocompleteCountQuery')->willReturn(0);
        $this->datasource->method('autocompleteQuery')->willReturnCallback(
            function (string $query, array $sorts, ?DatasourceParams $params): array {
                $this->query = $query;
                $this->params = $params;

                return [];
            }
        );
    }

    public function testRefusedWithoutIndexNorNote(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->autocomplete([]);
    }

    public function testAllowedWhenNoted(): void
    {
        $response = $this->autocomplete([], [], true);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testAllowedWithIndex(): void
    {
        $response = $this->autocomplete([], ['ROLE_CLIENT_INDEX']);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testAllowedWithShow(): void
    {
        $response = $this->autocomplete([], ['ROLE_CLIENT_SHOW']);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testNoteOfAnotherRouteIsNotEnough(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->autocomplete([], [], true, 'app_crudit_order_autocomplete');
    }

    public function testDefaultLimit(): void
    {
        $this->autocomplete(['limit' => '0'], ['ROLE_CLIENT_INDEX']);

        self::assertSame(20, $this->params?->getLimit());
        self::assertSame(0, $this->params?->getOffset());
    }

    public function testLimitIsCapped(): void
    {
        $this->autocomplete(['limit' => '100000', 'offset' => '-5'], ['ROLE_CLIENT_INDEX']);

        self::assertSame(100, $this->params?->getLimit());
        self::assertSame(0, $this->params?->getOffset());
    }

    public function testOffsetIsCapped(): void
    {
        $this->autocomplete(['offset' => '50000'], ['ROLE_CLIENT_INDEX']);

        self::assertSame(10000, $this->params?->getOffset());
    }

    public function testAllowedOnLocalizedRouteWhenNoted(): void
    {
        $response = $this->autocomplete([], [], true, self::ROUTE, ['_route' => self::ROUTE . '.fr', '_canonical_route' => self::ROUTE]);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testQueryIsLimited(): void
    {
        $this->autocomplete(['q' => '  a  b c d e f g h i j k l '], ['ROLE_CLIENT_INDEX']);
        self::assertSame('a b c d e f g h i j', $this->query);

        $this->autocomplete(['q' => str_repeat('é', 300)], ['ROLE_CLIENT_INDEX']);
        self::assertSame(str_repeat('é', 255), $this->query);
    }

    public function testQueryIsNotDecoded(): void
    {
        $this->autocomplete(['q' => '100%25'], ['ROLE_CLIENT_INDEX']);

        self::assertSame('100%25', $this->query);
    }

    /**
     * @param array<string, string> $query
     * @param string[] $roles
     * @param array<string, string> $attributes
     */
    private function autocomplete(
        array $query,
        array $roles = [],
        bool $noted = false,
        string $notedRoute = self::ROUTE,
        array $attributes = ['_route' => self::ROUTE],
    ): \Symfony\Component\HttpFoundation\Response {
        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('CLIENT');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getDefaultSort')->willReturn([]);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            fn(mixed $attribute) => in_array($attribute, $roles, true)
        );

        $user = new InMemoryUser('user', null, ['ROLE_USER']);
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.token_storage', $tokenStorage);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        $request = new Request($query, [], $attributes);
        $request->setSession(new Session(new MockArraySessionStorage()));
        if ($noted) {
            // The route is noted as on the page that displayed the field: when the router generates its URL.
            $requestStack = new RequestStack();
            $requestStack->push($request);
            $router = new AutocompleteAccessRouter($this->createMock(RouterInterface::class), $requestStack, $tokenStorage);
            $router->generate($notedRoute);
        }

        return $controller->autocomplete($request);
    }
}
