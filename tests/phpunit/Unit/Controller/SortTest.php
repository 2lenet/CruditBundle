<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class SortTest extends TestCase
{
    private AbstractDoctrineDatasource&MockObject $datasource;

    protected function setUp(): void
    {
        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
    }

    public function testValidCsrfTokenSorts(): void
    {
        $this->datasource->expects(self::once())->method('applySort')->with(['2', '1'], 'position');

        $response = $this->sort('valid');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testWrongCsrfTokenIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('applySort');

        $this->expectException(AccessDeniedException::class);

        $this->sort('wrong');
    }

    private function sort(string $csrfToken): JsonResponse
    {
        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getSortableField')->willReturn('position');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            fn(mixed $attribute): bool => $attribute === 'ROLE_ORDER_EDIT'
        );

        $csrfTokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(
            fn(CsrfToken $token): bool => $token->getId() === 'crudit' && $token->getValue() === 'valid'
        );

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.csrf.token_manager', $csrfTokenManager);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        $request = new Request([], [], [], [], [], ['HTTP_X_CSRF_TOKEN' => $csrfToken], '["2","1"]');
        $request->setMethod('POST');

        return $controller->sort($request);
    }
}
