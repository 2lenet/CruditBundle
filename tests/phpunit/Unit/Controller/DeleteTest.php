<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class DeleteTest extends TestCase
{
    private \stdClass $item;

    private AbstractDoctrineDatasource&MockObject $datasource;

    protected function setUp(): void
    {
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

    public function testWrongCsrfTokenIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('get');
        $this->datasource->expects(self::never())->method('delete');

        $this->expectException(AccessDeniedException::class);

        $this->delete('wrong');
    }

    public function testMissingCsrfTokenIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('delete');

        $this->expectException(AccessDeniedException::class);

        $this->delete(null);
    }

    private function delete(?string $csrfToken): Response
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

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        $request = new Request([], $csrfToken === null ? [] : ['_token' => $csrfToken], ['id' => '1']);
        $request->setMethod('POST');

        return $controller->delete($request);
    }
}
