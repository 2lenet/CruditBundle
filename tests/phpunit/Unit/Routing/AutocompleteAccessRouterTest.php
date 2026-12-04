<?php

namespace phpunit\Unit\Routing;

use Lle\CruditBundle\Routing\AutocompleteAccessRouter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

class AutocompleteAccessRouterTest extends TestCase
{
    private Request $request;

    private RequestStack $requestStack;

    private TokenStorage $tokenStorage;

    protected function setUp(): void
    {
        $this->request = new Request();
        $this->request->setSession(new Session(new MockArraySessionStorage()));

        $this->requestStack = new RequestStack();
        $this->requestStack->push($this->request);

        $this->tokenStorage = new TokenStorage();
        $user = new InMemoryUser('user', null, ['ROLE_USER']);
        $this->tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    public function testAutocompleteRouteIsNoted(): void
    {
        $url = $this->router()->generate('app_crudit_client_autocomplete');

        self::assertSame('/app_crudit_client_autocomplete', $url);
        self::assertTrue(AutocompleteAccessRouter::isNoted($this->request, 'app_crudit_client_autocomplete'));
        self::assertFalse(AutocompleteAccessRouter::isNoted($this->request, 'app_crudit_order_autocomplete'));
    }

    public function testRouteIsNotedOnce(): void
    {
        $router = $this->router();
        $router->generate('app_crudit_client_autocomplete');
        $router->generate('app_crudit_client_autocomplete');

        self::assertSame(
            ['app_crudit_client_autocomplete'],
            $this->request->getSession()->get(AutocompleteAccessRouter::SESSION_KEY)
        );
    }

    public function testOtherRouteIsNotNoted(): void
    {
        $this->router()->generate('app_crudit_client_index');

        self::assertFalse($this->request->getSession()->has(AutocompleteAccessRouter::SESSION_KEY));
    }

    public function testNothingIsNotedWithoutUser(): void
    {
        $this->tokenStorage->setToken(null);

        $this->router()->generate('app_crudit_client_autocomplete');

        self::assertFalse(AutocompleteAccessRouter::isNoted($this->request, 'app_crudit_client_autocomplete'));
    }

    public function testNothingIsNotedWithoutRequest(): void
    {
        $this->requestStack->pop();

        $url = $this->router()->generate('app_crudit_client_autocomplete');

        self::assertSame('/app_crudit_client_autocomplete', $url);
        self::assertFalse(AutocompleteAccessRouter::isNoted($this->request, 'app_crudit_client_autocomplete'));
    }

    public function testNotNotedWithoutSession(): void
    {
        self::assertFalse(AutocompleteAccessRouter::isNoted(new Request(), 'app_crudit_client_autocomplete'));
    }

    public function testContextIsDelegated(): void
    {
        $context = new RequestContext();
        $inner = $this->createMock(RouterInterface::class);
        $inner->expects(self::once())->method('setContext')->with($context);
        $inner->method('getContext')->willReturn($context);
        $inner->method('match')->with('/client/')->willReturn(['_route' => 'app_crudit_client_index']);

        $router = new AutocompleteAccessRouter($inner, $this->requestStack, $this->tokenStorage);
        $router->setContext($context);

        self::assertSame($context, $router->getContext());
        self::assertSame(['_route' => 'app_crudit_client_index'], $router->match('/client/'));
        self::assertSame([], $router->warmUp('/tmp'));
    }

    private function router(): AutocompleteAccessRouter
    {
        $inner = $this->createMock(RouterInterface::class);
        $inner->method('generate')->willReturnCallback(fn(string $name) => '/' . $name);

        return new AutocompleteAccessRouter($inner, $this->requestStack, $this->tokenStorage);
    }
}
