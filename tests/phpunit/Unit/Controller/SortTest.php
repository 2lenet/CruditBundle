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
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class SortTest extends TestCase
{
    private AbstractDoctrineDatasource&MockObject $datasource;

    /** @var array<string, \stdClass> */
    private array $entities = [];

    /**
     * A voter refuses ROLE_ORDER_EDIT on this object.
     */
    private ?object $refusedSubject = null;

    protected function setUp(): void
    {
        $this->entities = ['1' => new \stdClass(), '2' => new \stdClass(), '3' => new \stdClass()];

        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
        $this->datasource->method('get')->willReturnCallback(fn($id) => $this->entities[(string)$id] ?? null);
    }

    public function testSortIsApplied(): void
    {
        $this->datasource->expects(self::once())->method('applySort')->with(['3', '1', '2'], 'position');

        $response = $this->sort(json_encode(['3', '1', '2']));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testIntegerIdsAreAccepted(): void
    {
        $this->datasource->expects(self::once())->method('applySort');

        self::assertSame(Response::HTTP_OK, $this->sort(json_encode([2, 1]))->getStatusCode());
    }

    #[DataProvider('invalidBodyProvider')]
    public function testInvalidBodyIsRefused(string $body): void
    {
        $this->datasource->expects(self::never())->method('applySort');

        self::assertSame(Response::HTTP_BAD_REQUEST, $this->sort($body)->getStatusCode());
    }

    public static function invalidBodyProvider(): iterable
    {
        yield 'not json' => ['ids'];
        yield 'scalar' => ['1'];
        yield 'object' => ['{"a": "1", "b": "2"}'];
        yield 'nested array' => ['[["1"], "2"]'];
        yield 'empty id' => ['["1", ""]'];
        yield 'null id' => ['["1", null]'];
        yield 'duplicate ids' => ['["1", "1"]'];
        yield 'too many ids' => [json_encode(array_map('strval', range(1, 501)))];
    }

    public function testVoterCanRefuseOneEntity(): void
    {
        $this->refusedSubject = $this->entities['2'];
        $this->datasource->expects(self::never())->method('applySort');

        $response = $this->sort(json_encode(['1', '2', '3']));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('{"status":"ko"}', $response->getContent());
    }

    public function testRoleIsRequired(): void
    {
        $this->datasource->expects(self::never())->method('get');
        $this->datasource->expects(self::never())->method('applySort');

        $response = $this->sort(json_encode(['1']), []);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('{"status":"ko"}', $response->getContent());
    }

    public function testWrongCsrfTokenIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('get');
        $this->datasource->expects(self::never())->method('applySort');

        $response = $this->sort(json_encode(['1', '2']), csrfToken: 'wrong');

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('{"status":"ko"}', $response->getContent());
    }

    /**
     * @param string[] $roles
     */
    private function sort(string $body, array $roles = ['ROLE_ORDER_EDIT'], string $csrfToken = 'valid'): Response
    {
        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getSortableField')->willReturn('position');

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            function (mixed $attribute, mixed $subject = null) use ($roles): bool {
                if ($subject !== null && $subject === $this->refusedSubject) {
                    return false;
                }

                return in_array($attribute, $roles, true);
            }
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

        $request = new Request([], [], [], [], [], ['HTTP_X_CSRF_TOKEN' => $csrfToken], $body);
        $request->setMethod('POST');

        return $controller->sort($request);
    }
}
