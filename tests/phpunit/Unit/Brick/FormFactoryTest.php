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
use Lle\CruditBundle\Dto\BrickView;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private object $resource;

    /** canEdit() read on a record of record() */
    private int $canEditCalls = 0;

    private DatasourceInterface&MockObject $datasource;

    /** @var array<array{0: mixed, 1: mixed}> */
    private array $grantedChecks = [];

    protected function setUp(): void
    {
        $this->resource = new \stdClass();
        $this->datasource = $this->createMock(DatasourceInterface::class);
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

    public static function lockedProvider(): iterable
    {
        yield 'false' => [false, ''];
        yield 'a reason' => ['order.locked_invoiced', 'order.locked_invoiced'];
    }

    /**
     * A record that cannot be edited (canEdit()), its form on a tab or a page of the project: shown disabled with the
     * reason, a request sent by hand is not saved.
     */
    #[DataProvider('lockedProvider')]
    public function testALockedRecordIsNotSavedAndItsFormIsDisabled(bool|string $canEdit, string $locked): void
    {
        $this->resource = $this->record($canEdit);
        $this->datasource->expects(self::never())->method('save');

        $view = $this->buildView(null, $this->checker(fn() => true), ['label']);

        self::assertSame($locked, $view->getData()['locked']);
        self::assertSame('orders', $view->getData()['translation_domain']);
        self::assertTrue($view->getData()['form']->vars['disabled']);
        self::assertTrue($view->getData()['form']->children['label']->vars['disabled']);
    }

    public function testAnEditableRecordIsSaved(): void
    {
        $this->resource = $this->record(true);
        $this->datasource->expects(self::once())->method('save')->willReturn(true);

        $view = $this->buildView(null, $this->checker(fn() => true), ['label']);

        self::assertNull($view->getData()['locked']);
        self::assertFalse($view->getData()['form']->children['label']->vars['disabled']);
    }

    /** A form of a sublist creates a child: the parent locked does not stop it */
    public function testAFormOfASublistIsSavedUnderALockedRecord(): void
    {
        $this->resource = $this->record(false);
        $this->datasource->method('newInstance')->willReturn(new \stdClass());
        $this->datasource->expects(self::once())->method('save')->willReturn(true);

        $view = $this->buildView(null, $this->checker(fn() => true), sublist: true);

        self::assertNull($view->getData()['locked']);
        self::assertSame(0, $this->canEditCalls);
    }

    /** Without id, a creation: canEdit() of the new record is not read */
    public function testACreationIsSaved(): void
    {
        $created = $this->record(false);
        $this->datasource->method('newInstance')->willReturn($created);
        $this->datasource->expects(self::once())->method('save')->willReturn(true);

        $view = $this->buildView(null, $this->checker(fn() => true), id: null);

        self::assertNull($view->getData()['locked']);
        self::assertSame(0, $this->canEditCalls);
    }

    public function testCanEditIsNotReadForARefusedForm(): void
    {
        $this->resource = $this->record(false);
        $this->datasource->expects(self::never())->method('save');

        $view = $this->buildView('ROLE_ORDER_EDIT', $this->checker(fn() => false));

        self::assertNull($view->getData()['locked']);
        self::assertSame(0, $this->canEditCalls);
    }

    private function record(bool|string $canEdit): object
    {
        $read = function (): void {
            $this->canEditCalls++;
        };

        return new class ($canEdit, $read) {
            public ?string $label = 'label';

            public function __construct(private bool|string $canEdit, private \Closure $read)
            {
            }

            public function canEdit(): bool|string
            {
                ($this->read)();

                return $this->canEdit;
            }
        };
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

    /**
     * @param list<string> $fields of a form built from the fields (none: a FormType without field)
     */
    private function buildView(
        ?string $role,
        ?AuthorizationCheckerInterface $authorizationChecker,
        array $fields = [],
        ?string $id = '1',
        bool $sublist = false,
    ): BrickView {
        $this->datasource->method('get')->willReturnCallback(fn() => $this->resource);
        $requestStack = new RequestStack();
        $attributes = $id !== null ? ['id' => $id] : [];
        $requestStack->push(new Request([], ['form' => []], $attributes, [], [], ['REQUEST_METHOD' => 'POST']));

        $crudConfig = $this->createMock(CrudConfigInterface::class);
        $crudConfig->method('getDatasource')->willReturn($this->datasource);
        $crudConfig->method('getTranslationDomain')->willReturn('orders');
        $formConfig = FormConfig::new();
        $formConfig->setRole($role);
        $formConfig->addAuto($fields);
        if ($sublist) {
            $formConfig->setSublist(null);
        }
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

        return $factory->buildView($formConfig);
    }
}
