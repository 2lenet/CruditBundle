<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\FormBrick\FormFactory;
use Lle\CruditBundle\Contracts\SanitizerInterface;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Form\Type\GroupType;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Service\NavigationStack;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The form of a record that is its own form (lot 3.3.g): the sections kept (a section of the project that extends
 * GroupType included), the name of the form of the record refused to a tab of the same request only.
 */
class FormRecordTest extends TestCase
{
    private FormFactoryInterface $forms;

    /** A section of a project: its own type, whose parent is GroupType */
    private AbstractType $projectSection;

    private RequestStack $stack;

    private FormFactory $factory;

    protected function setUp(): void
    {
        $this->projectSection = new class extends AbstractType {
            public function getParent(): string
            {
                return GroupType::class;
            }
        };
        $this->forms = Forms::createFormFactoryBuilder()
            ->addType(new GroupType($this->createStub(SanitizerInterface::class)))
            ->addType($this->projectSection)
            ->getFormFactory();
        $this->stack = new RequestStack();
        $this->stack->push(new Request());
        $this->factory = new FormFactory(
            $this->createStub(ResourceResolver::class),
            $this->stack,
            $this->forms,
            new BrickResponseCollector(),
            $this->createStub(UrlGeneratorInterface::class),
            PropertyAccess::createPropertyAccessor(),
            new NavigationStack($this->stack),
            $this->createStub(AuthorizationCheckerInterface::class),
        );
    }

    public function testASectionOfTheProjectThatExtendsGroupTypeIsASection(): void
    {
        $form = $this->forms->createNamedBuilder('client')
            ->add('name', TextType::class)
            ->add('identity', $this->projectSection::class)
            ->add('email', TextType::class)
            ->add('details', GroupType::class)
            ->add('phone', TextType::class)
            ->getForm();

        $this->call('keepSections', $form, ['identity']);

        self::assertSame(['name', 'identity', 'email'], array_keys($form->all()), 'the section of the project is kept, with its fields');
    }

    public function testTheNameOfTheFormOfTheRecordIsRefusedToATabOfTheSameRequestOnly(): void
    {
        $record = $this->forms->createNamed('client');
        $this->call('checkName', $record, FormConfig::new()->setRecord(true));

        // Another request (a worker serves several): nothing is left of the first one
        $this->stack->pop();
        $this->stack->push(new Request());
        $this->call('checkName', $this->forms->createNamed('client'), FormConfig::new());

        $this->stack->pop();
        $this->stack->push(new Request());
        $this->call('checkName', $record, FormConfig::new()->setRecord(true));
        $this->expectException(CruditException::class);
        $this->call('checkName', $this->forms->createNamed('client'), FormConfig::new());
    }

    public function testATabBuiltBeforeTheFormOfTheRecordIsRefusedToo(): void
    {
        $this->call('checkName', $this->forms->createNamed('client'), FormConfig::new());

        $this->expectException(CruditException::class);
        $this->call('checkName', $this->forms->createNamed('client'), FormConfig::new()->setRecord(true));
    }

    private function call(string $method, FormInterface $form, mixed $argument): void
    {
        (new \ReflectionMethod($this->factory, $method))->invoke($this->factory, $form, $argument);
    }
}

