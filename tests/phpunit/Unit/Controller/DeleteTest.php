<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Service\NavigationStack;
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

class DeleteTest extends TestCase
{
    private \stdClass $item;

    private AbstractDoctrineDatasource&MockObject $datasource;

    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $this->item = new \stdClass();

        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
        $this->datasource->method('get')->willReturn($this->item);
        $this->datasource->method('getIdentifier')->willReturn('1');
    }

    public function testValidCsrfTokenDeletes(): void
    {
        $this->datasource->expects(self::once())->method('delete')->with('1');

        $response = $this->delete('valid');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/order', $response->getTargetUrl());
    }

    public function testWrongCsrfTokenRedirectsWithAMessage(): void
    {
        $this->datasource->expects(self::never())->method('get');
        $this->datasource->expects(self::never())->method('delete');

        $response = $this->delete('wrong');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/order', $response->getTargetUrl());
        self::assertSame(['crudit.flash.error.csrf'], $this->session->getFlashBag()->get('danger'));
    }

    public function testMissingCsrfTokenRedirectsWithAMessage(): void
    {
        $this->datasource->expects(self::never())->method('delete');

        $response = $this->delete(null);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(['crudit.flash.error.csrf'], $this->session->getFlashBag()->get('danger'));
    }

    public function testWrongCsrfTokenRedirectsToThePreviousPage(): void
    {
        $this->session->set(NavigationStack::SESSION_KEY, json_encode(['https://app.example.com/order', 'https://app.example.com/order/show/1']));
        $this->datasource->expects(self::never())->method('delete');

        $response = $this->delete('wrong');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('https://app.example.com/order/show/1', $response->getTargetUrl());
        self::assertSame(['crudit.flash.error.csrf'], $this->session->getFlashBag()->get('danger'));
    }

    /**
     * For the projects which override a route: denyAccessUnlessCsrfValid() still answers 403.
     */
    public function testDenyAccessUnlessCsrfValidThrows(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->delete('wrong', checkOnly: true);
    }

    public function testDenyAccessUnlessCsrfValidAcceptsTheHeader(): void
    {
        $this->delete(null, checkOnly: true, header: 'valid');

        $this->addToAssertionCount(1);
    }

    private function delete(?string $csrfToken, bool $checkOnly = false, ?string $header = null): ?Response
    {
        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getRootRoute')->willReturn('app_crudit_order');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            fn(mixed $attribute): bool => $attribute === 'ROLE_ORDER_DELETE'
        );

        $csrfTokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(
            fn(CsrfToken $token): bool => $token->getId() === 'crudit' && $token->getValue() === 'valid'
        );

        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnMap([['app_crudit_order_index', [], UrlGeneratorInterface::ABSOLUTE_PATH, '/order']]);

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.csrf.token_manager', $csrfTokenManager);
        $container->set('router', $router);

        $request = new Request(
            [],
            $csrfToken === null ? [] : ['_token' => $csrfToken],
            ['id' => '1'],
            server: ['HTTP_HOST' => 'app.example.com', 'HTTPS' => 'on'],
        );
        $request->setMethod('POST');
        $request->setSession($this->session);
        if ($header !== null) {
            $request->headers->set('X-CSRF-Token', $header);
        }
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $container->set('request_stack', $requestStack);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }

            public function checkCsrf(Request $request): void
            {
                $this->denyAccessUnlessCsrfValid($request);
            }
        };
        $controller->setContainer($container);

        if ($checkOnly) {
            $controller->checkCsrf($request);

            return null;
        }

        return $controller->delete($request);
    }
}
