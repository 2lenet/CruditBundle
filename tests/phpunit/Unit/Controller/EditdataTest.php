<?php

namespace phpunit\Unit\Controller;

use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Resolver\FieldResolver;
use Lle\CruditBundle\Twig\CruditExtension;
use Lle\CruditBundle\Twig\EditInPlaceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class EditdataTest extends TestCase
{
    private const PATH = '/order/editdata/1';

    private object $item;

    private AbstractDoctrineDatasource&MockObject $datasource;

    private LoggerInterface&MockObject $logger;

    /** @var array<array{0: mixed, 1: mixed}> */
    private array $grantedChecks = [];

    /**
     * A voter refuses ROLE_ORDER_EDIT on this object.
     */
    private ?object $refusedSubject = null;

    /** The CRUD that declares a sublist of orders */
    private ?CrudConfigInterface $sublistOwner = null;

    /** CSRF token sent by the editor, "valid" is the only valid one */
    private string $csrfToken = 'valid';

    /**
     * A voter grants ROLE_ORDER_EDIT on this object, even without the role (like an OwnUserVoter).
     */
    private ?object $grantedSubject = null;

    protected function setUp(): void
    {
        $this->item = new \stdClass();
        $this->item->locked = false;

        $this->datasource = $this->createMock(AbstractDoctrineDatasource::class);
        $this->datasource->method('get')->willReturnCallback(fn($id) => (string)$id === '1' ? $this->item : null);
        $this->datasource->method('save')->willReturn(true);

        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testDeclaredFieldIsSaved(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData')
            ->with($this->item, ['label' => 'new label'], []);
        $this->logger->expects(self::never())->method('warning');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testUndeclaredFieldIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');
        $this->logger->expects(self::once())->method('warning');

        $response = $this->editdata(
            [Field::new('label')->setEditInPlace(true), Field::new('roles')],
            ['roles' => ['ROLE_ADMIN']]
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testCascadeFieldMatchesOnId(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData');

        $response = $this->editdata([Field::new('address.city')->setEditInPlace(true)], ['address_city' => 'Lille']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testEditRoleIsCheckedOnTheResource(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata(
            [Field::new('label')->setEditable('app_crudit_order_editdata', 'ROLE_ORDER_LABEL_EIP')],
            ['label' => 'new label']
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertContains(['ROLE_ORDER_LABEL_EIP', $this->item], $this->grantedChecks);
    }

    public function testEditRoleIsGranted(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData');

        $response = $this->editdata(
            [Field::new('label')->setEditable('app_crudit_order_editdata', 'ROLE_ORDER_LABEL_EIP')],
            ['label' => 'new label'],
            ['ROLE_ORDER_LABEL_EIP']
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testFieldRoleIsChecked(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata(
            [Field::new('label')->setEditInPlace(true)->setRole('ROLE_ADMIN')],
            ['label' => 'new label']
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testEditableIfIsChecked(): void
    {
        $this->item->locked = true;
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata(
            [Field::new('label')->setEditInPlace(true)->setEditableIf(fn(\stdClass $item) => !$item->locked)],
            ['label' => 'new label']
        );

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testUndeclaredFieldIsSavedWhenNotStrict(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData');
        $this->logger->expects(self::once())->method('warning');

        $response = $this->editdata([], ['roles' => ['ROLE_ADMIN']], strict: false);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testRefusedFieldIsSavedWhenNotStrict(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData');
        $this->logger->expects(self::once())->method('warning');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)->setRole('ROLE_ADMIN')], ['label' => 'new label'], strict: false);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testUndeclaredFieldIsSavedWithTheScopeSignedByItsCell(): void
    {
        $this->datasource->expects(self::once())->method('fillFromData');
        $this->logger->expects(self::never())->method('warning');

        $response = $this->editdata([], ['quantity' => '3'], scope: $this->eip()->scope(self::PATH, 'quantity', null));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testTheScopeOfAnotherFieldIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');
        $this->logger->expects(self::once())->method('warning');

        $response = $this->editdata([], ['roles' => ['ROLE_ADMIN']], scope: $this->eip()->scope(self::PATH, 'quantity', null));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public static function sublistFieldProvider(): iterable
    {
        $field = static fn (): Field => Field::new('quantity')->setEditInPlace(true);
        $open = static fn (object $item): bool => !$item->locked;

        yield 'allowed' => [$field()->setEditableIf($open), false, [], true];
        yield 'locked since the page was shown' => [$field()->setEditableIf($open), true, [], false];
        yield 'editRole refused' => [$field()->setOptions(['editRole' => 'ROLE_QUANTITY']), false, [], false];
        yield 'editRole granted' => [$field()->setOptions(['editRole' => 'ROLE_QUANTITY']), false, ['ROLE_QUANTITY'], true];
        yield 'role of the field refused' => [$field()->setRole('ROLE_QUANTITY'), false, [], false];
        yield 'no longer editable' => [Field::new('quantity'), false, [], false];
        yield 'no longer in the sublist' => [Field::new('other')->setEditInPlace(true), false, [], false];
    }

    /** @param string[] $roles */
    #[DataProvider('sublistFieldProvider')]
    public function testAFieldOfASublistIsCheckedAgain(Field $field, bool $locked, array $roles, bool $saved): void
    {
        $this->item->locked = $locked;
        $this->declareSublist($field);
        $this->datasource->expects($saved ? self::once() : self::never())->method('fillFromData');
        $this->logger->expects($saved ? self::never() : self::once())->method('warning');

        $response = $this->editdata([], ['quantity' => '3'], $roles, scope: $this->sublistScope());

        self::assertSame($saved ? Response::HTTP_OK : Response::HTTP_FORBIDDEN, $response->getStatusCode());
        if ($saved) {
            self::assertSame($this->sublistOwner::class, $field->getSublistOwner(), 'the cell rendered again is signed as the first one');
        }
    }

    public function testASublistOfAnotherKindOfElementIsNotUsed(): void
    {
        $this->declareSublist(Field::new('quantity')->setEditInPlace(true), \DateTime::class);
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([], ['quantity' => '3'], scope: $this->sublistScope());

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testAnUnknownSublistOwnerIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([], ['quantity' => '3'], scope: $this->eip()->scope(self::PATH, 'quantity', null, 'App\\Unknown'));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testALockedFieldOfASublistIsSavedAndLoggedWhenNotStrict(): void
    {
        $this->declareSublist(Field::new('quantity')->setEditInPlace(true)->setEditableIf(static fn (): bool => false));
        $this->datasource->expects(self::once())->method('fillFromData');
        $this->logger->expects(self::once())->method('warning');

        $response = $this->editdata([], ['quantity' => '3'], strict: false, scope: $this->sublistScope());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testWrongCsrfTokenIsRefused(): void
    {
        $this->csrfToken = 'wrong';
        $this->datasource->expects(self::never())->method('fillFromData');
        $this->datasource->expects(self::never())->method('save');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new']);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testTwoFieldsAtOnceAreRefused(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label', 'roles' => ['ROLE_ADMIN']]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testInvalidDataIsRefused(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], 'label');

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testVoterCanRefuseTheResource(): void
    {
        $this->refusedSubject = $this->item;
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label']);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertContains(['ROLE_ORDER_EDIT', $this->item], $this->grantedChecks);
    }

    public function testVoterCanGrantTheResourceWithoutTheBareRole(): void
    {
        $this->grantedSubject = $this->item;
        $this->datasource->expects(self::once())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label'], editRole: false);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotContains(['ROLE_ORDER_EDIT', null], $this->grantedChecks);
    }

    public function testUnknownIdWithoutRoleIsDenied(): void
    {
        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label'], [], true, '2', false);

        // the same answer as for a refused resource: it does not tell whether the id exists
        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame([['ROLE_ORDER_EDIT', null]], $this->grantedChecks);
    }

    public function testUnknownIdWithRoleIsABadRequest(): void
    {
        $this->datasource->expects(self::never())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label'], [], true, '2');

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testNoCreationWithIdZero(): void
    {
        $this->datasource->expects(self::never())->method('newInstance');
        $this->datasource->expects(self::never())->method('fillFromData');
        $this->datasource->expects(self::never())->method('save');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label'], [], true, '0');

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public static function lockedProvider(): iterable
    {
        // The reason of the record in the domain of the CRUD, the message of Crudit without one
        yield 'a reason' => ['order.locked_invoiced', 'order.locked_invoiced@orders'];
        yield 'false' => [false, 'crudit.flash.error.edit_locked@LleCruditBundle'];
    }

    #[DataProvider('lockedProvider')]
    public function testALockedResourceIsRefused(bool|string $canEdit, string $message): void
    {
        $this->item = new class ($canEdit) {
            public function __construct(private bool|string $canEdit)
            {
            }

            public function canEdit(): bool|string
            {
                return $this->canEdit;
            }
        };
        $this->datasource->expects(self::never())->method('fillFromData');
        $this->datasource->expects(self::never())->method('save');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label']);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame(['status' => 'ko', 'message' => $message], json_decode($response->getContent(), true));
    }

    public function testAnEditableResourceIsSaved(): void
    {
        $this->item = new class {
            public function canEdit(): bool
            {
                return true;
            }
        };
        $this->datasource->expects(self::once())->method('fillFromData');

        $response = $this->editdata([Field::new('label')->setEditInPlace(true)], ['label' => 'new label']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    /**
     * @param Field[] $eipFields
     * @param string[] $roles granted in addition to ROLE_ORDER_EDIT
     */
    private function editdata(
        array $eipFields,
        mixed $data,
        array $roles = [],
        bool $strict = true,
        string $id = '1',
        bool $editRole = true,
        string $scope = '',
    ): Response
    {
        $config = $this->createMock(CrudConfigInterface::class);
        $config->method('getName')->willReturn('ORDER');
        $config->method('getDatasource')->willReturn($this->datasource);
        $config->method('getEipFields')->willReturn($eipFields);
        $config->method('getTranslationDomain')->willReturn('orders');

        if ($editRole) {
            $roles[] = 'ROLE_ORDER_EDIT';
        }
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            function (mixed $attribute, mixed $subject = null) use ($roles): bool {
                $this->grantedChecks[] = [$attribute, $subject];
                if ($subject !== null && $subject === $this->refusedSubject) {
                    return false;
                }
                if ($subject !== null && $subject === $this->grantedSubject && $attribute === 'ROLE_ORDER_EDIT') {
                    return true;
                }

                return in_array($attribute, $roles, true);
            }
        );

        $container = new Container();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('parameter_bag', new ParameterBag(['lle_crudit.eip_strict' => $strict]));
        $container->set('logger', $this->logger);
        $container->set(ConfigProvider::class, new ConfigProvider($this->sublistOwner ? [$this->sublistOwner] : []));
        $csrfTokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback(
            fn(CsrfToken $token): bool => $token->getId() === EditInPlaceExtension::TOKEN_ID && $token->getValue() === 'valid'
        );
        $container->set('security.csrf.token_manager', $csrfTokenManager);

        $controller = new class ($config) extends AbstractCrudController {
            use TraitCrudController;

            public function __construct(CrudConfigInterface $config)
            {
                $this->config = $config;
            }
        };
        $controller->setContainer($container);

        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());

        $request = new Request(
            [],
            ['data' => json_encode($data), '_token' => $this->csrfToken, '_scope' => $scope],
            ['id' => $id, '_route' => 'app_crudit_order_editdata'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => self::PATH],
        );
        $request->setMethod('POST');

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id, array $parameters = [], ?string $domain = null) => $id . '@' . $domain);
        $fieldResolver = $this->createMock(FieldResolver::class);
        $fieldResolver->method('resolveView')->willReturnCallback(
            static fn (Field $field): FieldView => (new FieldView($field, null))->setStringValue('')
        );

        return $controller->editdata(
            $id,
            $request,
            $translator,
            $validator,
            $fieldResolver,
            $this->eip(),
        );
    }

    /** Another CRUD declares, in a tab, a sublist of these elements with this field. */
    private function declareSublist(Field $field, string $className = \stdClass::class): void
    {
        $datasource = $this->createStub(AbstractDoctrineDatasource::class);
        $datasource->method('getClassName')->willReturn($className);
        $orders = $this->createStub(CrudConfigInterface::class);
        $orders->method('getDatasource')->willReturn($datasource);
        $tabs = TabConfig::new()->add('tab.orders', SublistConfig::new('client', $orders)->setFields([$field]));
        $this->sublistOwner = $this->createStub(CrudConfigInterface::class);
        $this->sublistOwner->method('getBrickConfigs')->willReturn([CrudConfigInterface::SHOW => [$tabs]]);
    }

    private function sublistScope(): string
    {
        return $this->eip()->scope(self::PATH, 'quantity', null, $this->sublistOwner::class);
    }

    private function eip(): EditInPlaceExtension
    {
        return new EditInPlaceExtension(
            $this->createMock(AuthorizationCheckerInterface::class),
            $this->createMock(RouterInterface::class),
            $this->createMock(CruditExtension::class),
            $this->createMock(TranslatorInterface::class),
            $this->createMock(CsrfTokenManagerInterface::class),
            'secret',
        );
    }
}
