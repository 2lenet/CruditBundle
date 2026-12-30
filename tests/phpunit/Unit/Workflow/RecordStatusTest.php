<?php

declare(strict_types=1);

namespace phpunit\Unit\Workflow;

use Lle\CruditBundle\Brick\ShowBrick\ShowStatus;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Field\TextField;
use Lle\CruditBundle\Field\WorkflowField;
use Lle\CruditBundle\Form\Type\GroupType;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Contracts\SanitizerInterface;
use Lle\CruditBundle\Workflow\RecordStatus;
use Lle\CruditBundle\Workflow\WorkflowStates;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\Metadata\InMemoryMetadataStore;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\SupportStrategy\InstanceOfSupportStrategy;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\TransitionBlocker;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The status of the record in its form (lot 3.3.g PR 2): a field only with a workflow field, the status put forward and
 * a state; its choices, the transitions of the user (role), shown when the guards allow them on the element as typed;
 * the transition checked again and applied with the save; the reason a guard gives.
 */
class RecordStatusTest extends TestCase
{
    private EventDispatcher $dispatcher;

    /** @var list<string> */
    private array $roles = ['ROLE_TICKET_WF_PLAN', 'ROLE_TICKET_WF_CANCEL'];

    /** @var list<Transition> transitions from "to_plan" more than "plan" and "cancel" */
    private array $transitions = [];

    protected function setUp(): void
    {
        $this->dispatcher = new EventDispatcher();
        // "plan" needs a technician, and says so; "cancel" is refused by an expression (no words for the user) when locked
        $this->dispatcher->addListener('workflow.ticket.guard.plan', function (GuardEvent $event): void {
            $ticket = $event->getSubject();
            if ($ticket instanceof RecordTicket && $ticket->getTechnician() === null) {
                $event->addTransitionBlocker(new TransitionBlocker('Assign a technician first.', 'technician'));
            }
        });
        $this->dispatcher->addListener('workflow.ticket.guard.cancel', function (GuardEvent $event): void {
            $ticket = $event->getSubject();
            if ($ticket instanceof RecordTicket && $ticket->locked) {
                $event->addTransitionBlocker(TransitionBlocker::createBlockedByExpressionGuardListener('subject.locked'));
            }
        });
    }

    public function testTheStatusIsTheFirstFieldOfTheForm(): void
    {
        $form = $this->form(new RecordTicket('to_plan'));

        self::assertSame([RecordStatus::FIELD, 'technician'], array_keys($form->createView()->children));
        $options = $form->get(RecordStatus::FIELD)->getConfig()->getOptions();
        self::assertSame(['' => 'wf.state.to_plan', 'plan' => 'wf.state.planned', 'cancel' => 'wf.state.cancelled'], $this->labels($form));
        self::assertFalse($options['mapped']);
        self::assertFalse($options['disabled']);
        self::assertSame('/ticket/status-preview/1', $options['attr']['data-2lenet--crudit-bundle--record-status-url-value']);
    }

    public function testTheStatusIsTheFirstFieldOfTheFirstSection(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket, sections: true);
        $view = $form->createView();
        self::assertSame(RecordStatus::FIELD, array_key_first($view->children), 'the first field of the form');

        $this->recordStatus()->finishView($view, $form, $ticket);
        self::assertSame(['main', RecordStatus::FIELD, 'technician', 'other', 'note'], array_keys($view->children));
    }

    public function testNoStatusWithoutWorkflowFieldNotPutForwardOrWithoutState(): void
    {
        self::assertFalse($this->form(new RecordTicket('to_plan'), [Field::new('technician')])->has(RecordStatus::FIELD));
        self::assertFalse($this->form(new RecordTicket('to_plan'), null, false)->has(RecordStatus::FIELD));
        self::assertFalse($this->form(new RecordTicket(null))->has(RecordStatus::FIELD));
    }

    public function testNoStatusWithoutTheRoleOfTheField(): void
    {
        $fields = [Field::new('status', 'workflow')->setRole('ROLE_STATUS'), Field::new('technician')];

        self::assertFalse($this->form(new RecordTicket('to_plan'), $fields)->has(RecordStatus::FIELD));

        $this->roles[] = 'ROLE_STATUS';
        self::assertTrue($this->form(new RecordTicket('to_plan'), $fields)->has(RecordStatus::FIELD));
    }

    public function testTheChoicesAreTheTransitionsOfTheRole(): void
    {
        $this->roles = ['ROLE_TICKET_WF_CANCEL'];
        $form = $this->form(new RecordTicket('to_plan'));
        $options = $form->get(RecordStatus::FIELD)->getConfig()->getOptions();

        self::assertSame(['' => 'wf.state.to_plan', 'cancel' => 'wf.state.cancelled'], $this->labels($form));
        // A transition `danger` is confirmed before the save
        $attributes = $options['choice_attr'](null, null, 'cancel');
        self::assertArrayHasKey('data-danger', $attributes);
        self::assertSame('crudit.workflow.question_entity', $attributes['data-confirm-text']);
    }

    public function testReadOnlyWithoutTransition(): void
    {
        $this->roles = [];
        $form = $this->form(new RecordTicket('to_plan'));
        $options = $form->get(RecordStatus::FIELD)->getConfig()->getOptions();

        self::assertSame(['' => 'wf.state.to_plan'], $this->labels($form));
        self::assertTrue($options['disabled']);
    }

    public function testTheViewShowsTheTransitionsTheGuardsAllowOnTheElementAsTyped(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => '', 'technician' => '']);

        self::assertSame(['', 'cancel'], $this->viewChoices($form, $ticket));

        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => '', 'technician' => 'Alice']);

        self::assertSame(['', 'plan', 'cancel'], $this->viewChoices($form, $ticket));
    }

    public function testTransitionsToTheSameStateOrToTheCurrentOneKeepTheirChoice(): void
    {
        // "schedule" leads to "planned" as "plan" does, "retry" loops on "to_plan", the current state
        $this->transitions = [new Transition('schedule', 'to_plan', 'planned'), new Transition('retry', 'to_plan', 'to_plan')];
        array_push($this->roles, 'ROLE_TICKET_WF_SCHEDULE', 'ROLE_TICKET_WF_RETRY');
        $ticket = new RecordTicket('to_plan');
        $ticket->setTechnician('Alice');
        $form = $this->form($ticket);

        self::assertSame([
            '' => 'wf.state.to_plan',
            'plan' => 'wf.state.planned',
            'cancel' => 'wf.state.cancelled',
            'schedule' => 'wf.state.planned',
            'retry' => 'wf.state.to_plan',
        ], $this->labels($form), 'the status kept is still a choice, the first: the one of the page');
        self::assertSame(['', 'plan', 'cancel', 'schedule', 'retry'], $this->viewChoices($form, $ticket));

        $form->submit(['technician' => 'Alice']);
        self::assertTrue($this->recordStatus()->apply($form, $ticket));
        self::assertSame('to_plan', $ticket->getStatus(), 'nothing chosen, nothing applied');
        self::assertSame(['schedule', 'retry'], array_slice(array_column($this->recordStatus()->preview($form, $ticket)['transitions'], 'value'), 2));
    }

    public function testTheTransitionIsAppliedWithTheSave(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => 'plan', 'technician' => 'Alice']);

        self::assertTrue($this->recordStatus()->apply($form, $ticket));
        self::assertSame('planned', $ticket->getStatus());
    }

    public function testNoTransitionChosenKeepsTheStatus(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => '', 'technician' => 'Alice']);

        self::assertTrue($this->recordStatus()->apply($form, $ticket));
        self::assertSame('to_plan', $ticket->getStatus());
    }

    public function testATransitionTheValuesNoLongerAllowIsAnErrorOfTheField(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => 'plan', 'technician' => '']);

        self::assertFalse($this->recordStatus()->apply($form, $ticket));
        self::assertSame('to_plan', $ticket->getStatus());
        $errors = $form->get(RecordStatus::FIELD)->getErrors();
        self::assertCount(1, $errors);
        // The message, then the reason the guard gives
        self::assertSame('crudit.workflow.not_possible Assign a technician first.', $errors[0]->getMessage());
    }

    public function testTheRoleIsCheckedAgainOnTheSave(): void
    {
        $ticket = new RecordTicket('to_plan');
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => 'plan', 'technician' => 'Alice']);
        // The role taken away between the display and the save
        $this->roles = [];

        self::assertFalse($this->recordStatus()->apply($form, $ticket));
        self::assertSame('to_plan', $ticket->getStatus());
        self::assertSame('crudit.workflow.forbidden', $form->get(RecordStatus::FIELD)->getErrors()[0]->getMessage());
    }

    public function testThePreviewGivesTheReasonOfAGuardNotTheExpression(): void
    {
        $ticket = new RecordTicket('to_plan');
        $ticket->locked = true;
        $form = $this->form($ticket);
        $form->submit([RecordStatus::FIELD => '', 'technician' => '']);

        $preview = $this->recordStatus()->preview($form, $ticket);

        self::assertSame('wf.state.to_plan', $preview['current']);
        self::assertSame([], $preview['transitions']);
        self::assertSame(['plan' => 'Assign a technician first.', 'cancel' => ''], $preview['blocked']);

        $ticket->locked = false;
        $ticket->setTechnician('Alice');
        $preview = $this->recordStatus()->preview($form, $ticket);
        self::assertSame(['plan', 'cancel'], array_column($preview['transitions'], 'value'));
        self::assertSame([], $preview['blocked']);
    }

    /**
     * @return array<string, string> the value of each choice, its label
     */
    private function labels(FormInterface $form): array
    {
        $labels = [];
        foreach ($form->createView()->children[RecordStatus::FIELD]->vars['choices'] as $choice) {
            $labels[$choice->value] = (string) $choice->label;
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    private function viewChoices(FormInterface $form, RecordTicket $ticket): array
    {
        $view = $form->createView();
        $this->recordStatus()->finishView($view, $form, $ticket);

        return array_values(array_map(fn ($choice) => $choice->value, $view->children[RecordStatus::FIELD]->vars['choices']));
    }

    /**
     * @param list<Field>|null $fields null: the status and the technician
     */
    private function form(RecordTicket $ticket, ?array $fields = null, bool $inHeader = true, bool $sections = false): FormInterface
    {
        $config = $this->createStub(CrudConfigInterface::class);
        $config->method('getFields')->willReturn($fields ?? [Field::new('status', 'workflow'), Field::new('technician')]);
        $config->method('isShowStatusInHeader')->willReturn($inHeader);
        $config->method('getTranslationDomain')->willReturn('messages');
        $config->method('getRootRoute')->willReturn('ticket');

        $builder = Forms::createFormFactoryBuilder()
            ->addType(new GroupType($this->createStub(SanitizerInterface::class)))
            ->getFormFactory()
            ->createBuilder(FormType::class, $ticket, ['data_class' => RecordTicket::class]);
        if ($sections) {
            $builder->add('main', GroupType::class, ['mapped' => false]);
        }
        $builder->add('technician', TextType::class, ['required' => false]);
        if ($sections) {
            $builder
                ->add('other', GroupType::class, ['mapped' => false])
                ->add('note', TextType::class, ['mapped' => false, 'required' => false]);
        }
        $form = $builder->getForm();
        $this->recordStatus()->add($form, $config, $ticket);

        return $form;
    }

    private function recordStatus(): RecordStatus
    {
        $transitions = [
            new Transition('plan', 'to_plan', 'planned'),
            new Transition('cancel', 'to_plan', 'cancelled'),
            ...$this->transitions,
        ];
        /** @var \SplObjectStorage<Transition, array> $transitionsMetadata */
        $transitionsMetadata = new \SplObjectStorage();
        $transitionsMetadata[$transitions[1]] = ['danger' => true];
        $definition = new Definition(
            ['to_plan', 'planned', 'cancelled'],
            $transitions,
            'to_plan',
            new InMemoryMetadataStore([], ['cancelled' => ['tone' => 'danger']], $transitionsMetadata),
        );
        $registry = new Registry();
        $registry->addWorkflow(
            new StateMachine($definition, new MethodMarkingStore(true, 'status'), $this->dispatcher, 'ticket'),
            new InstanceOfSupportStrategy(RecordTicket::class),
        );

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(fn (mixed $role): bool => in_array($role, $this->roles, true));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(fn (string $route, array $parameters): string => match ($route) {
            'ticket_statuspreview' => '/ticket/status-preview/' . $parameters['id'],
            default => throw new \LogicException($route),
        });

        $twig = new Environment(new ArrayLoader());
        $parameters = new ParameterBag();

        return new RecordStatus(
            new ShowStatus(new FieldRegistry([new TextField($twig, $parameters), new WorkflowField($twig, $parameters)])),
            new WorkflowStates($registry, $authorizationChecker),
            new IdentityTranslator(),
            $urlGenerator,
            $authorizationChecker,
        );
    }
}

class RecordTicket implements \Stringable
{
    public bool $locked = false;

    private ?string $technician = null;

    public function __construct(private ?string $status)
    {
    }

    public function getId(): int
    {
        return 1;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): void
    {
        $this->status = $status;
    }

    public function getTechnician(): ?string
    {
        return $this->technician;
    }

    public function setTechnician(?string $technician): void
    {
        $this->technician = $technician;
    }

    public function __toString(): string
    {
        return 'Ticket T-1';
    }
}
