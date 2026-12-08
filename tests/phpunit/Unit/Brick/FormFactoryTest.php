<?php

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\FormBrick\FormFactory;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Service\NavigationStack;
use phpunit\Unit\DeprecationCaptureTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Validation;

/**
 * The role of a form brick is checked with the resource, like its template: a refused form is not handled nor saved.
 */
class FormFactoryTest extends TestCase
{
    use DeprecationCaptureTrait;

    private \stdClass $resource;

    private DatasourceInterface&MockObject $datasource;

    /** @var array<array{0: mixed, 1: mixed}> */
    private array $grantedChecks = [];

    protected function setUp(): void
    {
        $this->resource = new \stdClass();
        $this->datasource = $this->createMock(DatasourceInterface::class);
        $this->datasource->method('get')->willReturn($this->resource);
    }

    public function testGrantedFormIsSavedAndCheckedWithTheResource(): void
    {
        $this->datasource->expects(self::once())->method('save')->with($this->resource)->willReturn(true);

        $deprecations = self::captureDeprecations(
            fn() => $this->buildView('ROLE_ORDER_EDIT', $this->checker(fn($subject) => $subject === $this->resource)),
        );

        self::assertSame([['ROLE_ORDER_EDIT', $this->resource]], $this->grantedChecks);
        self::assertSame([], $deprecations);
    }

    public function testRefusedFormIsNotSaved(): void
    {
        $this->datasource->expects(self::never())->method('save');

        $this->buildView('ROLE_ORDER_EDIT', $this->checker(fn() => false));
    }

    public function testFormWithoutRoleIsSaved(): void
    {
        $this->datasource->expects(self::once())->method('save')->willReturn(true);

        $this->buildView(null, $this->checker(fn() => false));

        self::assertSame([], $this->grantedChecks);
    }

    public function testWithoutAuthorizationCheckerTheFormIsSaved(): void
    {
        $this->datasource->expects(self::once())->method('save')->willReturn(true);

        $deprecations = self::captureDeprecations(fn() => $this->buildView('ROLE_ORDER_EDIT', null));

        self::assertCount(1, $deprecations);
        self::assertStringContainsString('FormFactory" without an authorization checker is deprecated', $deprecations[0]);
    }

    /**
     * @param \Closure(mixed): bool $grant
     */
    private function checker(\Closure $grant): AuthorizationCheckerInterface
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(
            function (mixed $attribute, mixed $subject = null) use ($grant): bool {
                $this->grantedChecks[] = [$attribute, $subject];

                return $grant($subject);
            }
        );

        return $checker;
    }

    private function buildView(?string $role, ?AuthorizationCheckerInterface $authorizationChecker): void
    {
        $requestStack = new RequestStack();
        $requestStack->push(new Request([], ['form' => []], ['id' => '1'], [], [], ['REQUEST_METHOD' => 'POST']));

        $crudConfig = $this->createMock(CrudConfigInterface::class);
        $crudConfig->method('getDatasource')->willReturn($this->datasource);
        $formConfig = FormConfig::new();
        $formConfig->setRole($role);
        $formConfig->setCrudConfig($crudConfig)->setPageKey(CrudConfigInterface::EDIT)->setId('form');

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/order');

        $factory = new FormFactory(
            $this->createStub(ResourceResolver::class),
            $requestStack,
            Forms::createFormFactoryBuilder()
                ->addExtension(new HttpFoundationExtension())
                ->addExtension(new ValidatorExtension(Validation::createValidator()))
                ->getFormFactory(),
            new BrickResponseCollector(),
            $urlGenerator,
            PropertyAccess::createPropertyAccessor(),
            new NavigationStack($requestStack),
            $authorizationChecker,
        );

        $factory->buildView($formConfig);
    }
}
