<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Brick\BrickResponse\RedirectBrickResponse;
use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\FormBrick\FormFactory;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Service\NavigationStack;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Validation;

/**
 * "Save and create a new item" (lot 3.2.d): the button `crudit_save_and_new` sends to the creation form of the CRUD with
 * the query of the request, when it is offered (a creation, the right to create, a creation page).
 */
class FormSaveAndNewTest extends TestCase
{
    public function testItGoesToTheCreationFormWithTheQueryOfTheRequest(): void
    {
        $redirect = $this->submit(['crudit_save_and_new' => '1'], ['company' => '12', 'tab' => 'visits']);

        self::assertSame('/new?company=12', $redirect);
    }

    public function testSaveGoesWhereTheProjectWantedAndIgnoresTheCreationForm(): void
    {
        $redirect = $this->submit([], [], successRedirectPath: Path::new('app_done'));

        self::assertSame('/done', $redirect);
    }

    public function testSaveAndNewIgnoresTheSuccessRedirectPathOfTheProject(): void
    {
        $redirect = $this->submit(['crudit_save_and_new' => '1'], [], successRedirectPath: Path::new('app_done'));

        self::assertSame('/new', $redirect);
    }

    public function testWithoutTheRightToCreateItIsNotHonoured(): void
    {
        self::assertSame('/list', $this->submit(['crudit_save_and_new' => '1'], [], granted: false));
    }

    public function testWithoutACreationPageItIsNotHonoured(): void
    {
        self::assertSame('/list', $this->submit(['crudit_save_and_new' => '1'], [], newRoute: false));
    }

    public function testItIsNotHonouredWhenTheRecordIsModified(): void
    {
        self::assertSame('/list', $this->submit(['crudit_save_and_new' => '1'], [], recordId: 5));
    }

    public function testACreationRouteWithAnIdIsStillACreation(): void
    {
        // A creation under a parent: the route carries the id of the parent, the record is new
        self::assertSame('/new', $this->submit(['crudit_save_and_new' => '1'], [], id: '9'));
    }

    public function testAProjectCanOfferItOnAModification(): void
    {
        self::assertSame('/new', $this->submit(['crudit_save_and_new' => '1'], [], recordId: 5, config: FormConfig::new()->setSaveAndNew(true)));
    }

    public function testAProjectCanRemoveItFromAScreen(): void
    {
        self::assertSame('/list', $this->submit(['crudit_save_and_new' => '1'], [], config: FormConfig::new()->setSaveAndNew(false)));
    }

    public function testTheFormOfARecordGoesBackToTheRecordWithoutSaveAndNew(): void
    {
        // Lot 3.3.g: the record that is its own form, saved, is shown again; "Save and create another" is never offered
        $redirect = $this->submit(['crudit_save_and_new' => '1'], [], id: '5', config: FormConfig::new()->setRecord(true)->setSaveAndNew(true), recordId: 5);

        self::assertSame('/app_show?id=5', $redirect);
    }

    public function testTheFormOfARecordGoesWhereTheProjectWanted(): void
    {
        $redirect = $this->submit([], [], successRedirectPath: Path::new('app_done'), id: '5', config: FormConfig::new()->setRecord(true), recordId: 5);

        self::assertSame('/done?id=5', $redirect);
    }

    public function testAnInvalidFormDoesNotRedirectAndHasNoToast(): void
    {
        [$factory, $collector, $session] = $this->factory(['crudit_save_and_new' => '1'], [], invalid: true);
        $this->bind($factory, $this->config());

        self::assertSame([], $this->redirects($collector));
        self::assertSame([], $session->getFlashBag()->peekAll());
    }

    public function testAProjectWithItsOwnTemplateKeepsTheToastOfError(): void
    {
        [$factory, , $session] = $this->factory([], [], invalid: true);
        $config = $this->config();
        $config->setTemplate('project/form.html.twig');
        $this->bind($factory, $config);

        self::assertSame(['danger' => ['crudit.message.error']], $session->getFlashBag()->peekAll());
    }

    public function testTheOptionsOfTheBarHaveTheirDefaults(): void
    {
        $config = FormConfig::new();
        self::assertTrue($config->isSticky());
        self::assertTrue($config->isClientValidation());
        self::assertNull($config->getSaveAndNew());
        self::assertNull($config->getSubject());
        self::assertFalse($config->hasMessageError());
        self::assertFalse(FormConfig::new(['horizontalForm' => true])->isSticky());
        self::assertTrue(FormConfig::new(['horizontalForm' => true])->setSticky(true)->isSticky());
        self::assertTrue($config->setFlashMessageError('Oops')->hasMessageError());
    }

    /**
     * @param array<string, string> $post
     * @param array<string, string> $query
     */
    private function submit(
        array $post,
        array $query,
        ?Path $successRedirectPath = null,
        bool $granted = true,
        bool $newRoute = true,
        ?string $id = null,
        ?FormConfig $config = null,
        ?int $recordId = null,
    ): string {
        [$factory, $collector] = $this->factory($post, $query, granted: $granted, newRoute: $newRoute, id: $id);
        $config = $this->config($config);
        $config->setSuccessRedirectPath($successRedirectPath);
        $this->bind($factory, $config, $recordId);
        $redirects = $this->redirects($collector);

        self::assertCount(1, $redirects);

        return $redirects[0];
    }

    private function config(?FormConfig $config = null): FormConfig
    {
        $crud = new class extends AbstractCrudConfig {
            public function getFields(string $key): array
            {
                return [];
            }

            public function getRootRoute(): string
            {
                return 'app';
            }

            public function getAfterEditPath(): ?Path
            {
                return null;
            }
        };
        $datasource = $this->createStub(DatasourceInterface::class);
        $datasource->method('save')->willReturn(true);
        $config ??= FormConfig::new();
        (new \ReflectionProperty(AbstractBrickConfig::class, 'crudConfig'))->setValue($config, $crud);
        $config->setDatasource($datasource);

        return $config;
    }

    /**
     * @param array<string, string> $post
     * @param array<string, string> $query
     *
     * @return array{FormFactory, BrickResponseCollector, Session}
     */
    private function factory(array $post, array $query, bool $granted = true, bool $newRoute = true, ?string $id = null, bool $invalid = false): array
    {
        $request = Request::create('/edit', 'POST', ['form' => ['name' => $invalid ? '' : 'x']] + $post, [], [], [], null);
        $request->query->replace($query);
        if (null !== $id) {
            $request->attributes->set('id', $id);
        }
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static function (string $route, array $params = []) use ($newRoute): string {
            if ('app_new' === $route && !$newRoute) {
                throw new RouteNotFoundException();
            }
            $path = ['app_new' => '/new', 'app_done' => '/done', 'app_index' => '/list'][$route] ?? '/' . $route;

            $query = http_build_query($params);

            return $path . ('' === $query ? '' : '?' . $query);
        });
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);
        $collector = new BrickResponseCollector();

        $factory = new FormFactory(
            $this->createStub(ResourceResolver::class),
            $stack,
            Forms::createFormFactory(),
            $collector,
            $urls,
            PropertyAccess::createPropertyAccessor(),
            new NavigationStack($stack),
            $checker,
        );

        return [$factory, $collector, $session];
    }

    private function bind(FormFactory $factory, FormConfig $config, ?int $recordId = null): void
    {
        // A record that is new while it has no id, modified once it has one (an anonymous class: the tests have no autoload)
        $resource = new class {
            public ?string $name = null;

            public ?int $id = null;

            public function getId(): ?int
            {
                return $this->id;
            }
        };
        $resource->id = $recordId;
        $form = Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory()
            ->createBuilder(FormType::class, $resource, ['data_class' => $resource::class])
            ->add('name', TextType::class, ['constraints' => [new \Symfony\Component\Validator\Constraints\NotBlank()]])
            ->getForm();
        (new \ReflectionMethod(FormFactory::class, 'bindRequest'))->invoke($factory, $form, $config, $resource);
    }

    /**
     * @return list<string>
     */
    private function redirects(BrickResponseCollector $collector): array
    {
        $property = new \ReflectionProperty(BrickResponseCollector::class, 'responses');
        $urls = [];
        foreach ($property->getValue($collector) as $response) {
            if ($response instanceof RedirectBrickResponse) {
                $urls[] = (new \ReflectionProperty($response, 'url'))->getValue($response);
            }
        }

        return $urls;
    }
}
