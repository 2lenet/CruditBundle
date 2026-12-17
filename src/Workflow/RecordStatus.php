<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Workflow;

use Lle\CruditBundle\Action\ActionView;
use Lle\CruditBundle\Brick\ShowBrick\ShowStatus;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Workflow\Exception\LogicException as WorkflowLogicException;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * - The status is the one of the header of the record (ShowStatus::find(): the first workflow field of getFields(SHOW),
 *   isShowStatusInHeader()): on the record that is a form, it leaves the header for the form. An element without state
 *   has no status in the form.
 * - The guards are evaluated on the values typed: the choices are the transitions from the current state that the user
 *   may apply (role ROLE_<WORKFLOW>_WF_<TRANSITION>), shown when their guard allows them on the element as typed
 *   (finishView(), after the form has filled it; preview() for the page, as the user types).
 * - On the save, the transition chosen is checked again on the element as typed, then applied (apply()): a status that
 *   the values do not allow is an error of the field, never saved.
 */
class RecordStatus
{
    /** The field of the status in the form of the record (not mapped: the transition is applied by apply()) */
    public const FIELD = '_crudit_status';

    /** Attribute of the request: the form of the record is filled without being saved, for preview() */
    public const PREVIEW = '_crudit_status_preview';

    private const CONTROLLER = '2lenet--crudit-bundle--record-status';

    /** The blockers that are not words for the user: the expression of a guard (`guard:`), the marking */
    private const TECHNICAL_BLOCKERS = [
        TransitionBlocker::BLOCKED_BY_MARKING,
        TransitionBlocker::BLOCKED_BY_EXPRESSION_GUARD_LISTENER,
        TransitionBlocker::UNKNOWN,
    ];

    public function __construct(
        private readonly ShowStatus $showStatus,
        private readonly WorkflowStates $workflowStates,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * Whether the form of the record has the status (add()): a workflow with a state for the element, the field of the
     * status and its role (as the ResourceResolver checks it in the header of the record read). The header shows it
     * when the form does not (LinksFactory).
     */
    public function shows(CrudConfigInterface $crudConfig, object $resource): bool
    {
        $field = $this->showStatus->find($crudConfig);
        if ($field === null || $this->workflow($crudConfig, $resource) === null) {
            return false;
        }

        return $field->getRole() === null || $this->authorizationChecker->isGranted($field->getRole());
    }

    public function workflow(CrudConfigInterface $crudConfig, object $resource): ?WorkflowInterface
    {
        $field = $this->showStatus->find($crudConfig);
        if ($field === null) {
            return null;
        }
        $name = $field->getOptions()['name'] ?? null;
        try {
            $workflow = $this->workflowStates->workflow($resource, \is_string($name) ? $name : null);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $this->workflowStates->places($workflow, $resource) === [] ? null : $workflow;
    }

    /**
     * The field of the status, first in the form: the current state (an empty value, the status kept) and the
     * transitions the user may apply from it. Without any, the field is read only (disabled).
     */
    public function add(FormInterface $form, CrudConfigInterface $crudConfig, object $resource): void
    {
        $workflow = $this->workflow($crudConfig, $resource);
        $field = $this->showStatus->find($crudConfig);
        if ($workflow === null || $field === null || !$this->shows($crudConfig, $resource)) {
            return;
        }

        $current = $this->current($workflow, $resource);
        // The values are the names of the transitions (the current state: an empty value), never their labels: two
        // transitions to the same state, or one that loops on the current state, keep their own choice
        $labels = ['' => $current];
        $attributes = ['' => ['data-tone' => $this->tone($workflow, $resource)]];
        foreach ($this->candidates($workflow, $resource) as $transition) {
            $labels[$transition->name] = $this->stateLabel($transition->to->place);
            $attributes[$transition->name] = $this->optionAttributes($transition, $resource);
        }
        $choices = array_map('strval', array_keys($labels));

        $form->add(self::FIELD, ChoiceType::class, [
            'label' => $field->getLabel(),
            'translation_domain' => $crudConfig->getTranslationDomain(),
            'choices' => $choices,
            'choice_label' => static fn (mixed $choice): string => $labels[(string) $choice] ?? (string) $choice,
            'choice_translation_domain' => false,
            'choice_attr' => static fn (mixed $choice, mixed $key, mixed $value): array => $attributes[(string) $value] ?? [],
            'data' => '',
            'mapped' => false,
            // The current state is a real choice, of empty value: "required" would refuse it in the browser
            'required' => false,
            'placeholder' => false,
            'disabled' => \count($choices) === 1,
            // The first field of the form; shown in its first section (finishView())
            'priority' => 1000,
            'attr' => [
                'data-crudit-record-status' => $workflow->getName(),
                'data-controller' => self::CONTROLLER,
                // The statuses are read again as the user types (route statusPreview of the CRUD)
                'data-' . self::CONTROLLER . '-url-value' => $this->urlGenerator->generate(
                    $crudConfig->getRootRoute() . '_statuspreview',
                    ['id' => method_exists($resource, 'getId') ? $resource->getId() : null],
                ),
                // "Status set back to « To plan »: « %to% » is no longer possible.", %to% given by the page
                'data-' . self::CONTROLLER . '-restored-value' => $this->translator->trans(
                    'crudit.workflow.restored',
                    ['%from%' => $current],
                    'LleCruditBundle',
                ),
            ],
        ]);
    }

    /**
     * Only the transitions that the guards allow on the element as typed (the form has filled it), the current state
     * always: the choices of the field, in its view.
     */
    public function finishView(FormView $view, FormInterface $form, object $resource): void
    {
        if (!$form->has(self::FIELD) || !isset($view->children[self::FIELD])) {
            return;
        }
        $this->place($view);
        $workflow = $this->workflowStates->workflow($resource, $this->name($form));
        $enabled = array_keys($this->enabled($workflow, $resource));
        $field = $view->children[self::FIELD];
        /** @var array<int|string, \Symfony\Component\Form\ChoiceList\View\ChoiceView> $choices */
        $choices = $field->vars['choices'];
        $field->vars['choices'] = array_filter(
            $choices,
            static fn ($choice): bool => $choice->value === '' || \in_array($choice->value, $enabled, true),
        );
    }

    /**
     * The status is the first field of the first section (GroupType), as in the mock-up: the view only is ordered, the
     * form is not touched (a field taken out and put back would be given the data of the element again).
     */
    private function place(FormView $view): void
    {
        $status = $view->children[self::FIELD];
        $others = array_diff_key($view->children, [self::FIELD => true]);
        $first = array_key_first($others);
        $section = $first !== null && ($others[$first]->vars['isGroup'] ?? false) ? [$first => $others[$first]] : [];
        $view->children = $section + [self::FIELD => $status] + $others;
    }

    /**
     * The form is valid: the transition chosen, if any, is checked again on the element as typed, then applied (the
     * caller saves it). False: it is not possible any more, the field has the error, nothing must be saved.
     */
    public function apply(FormInterface $form, object $resource): bool
    {
        if (!$form->has(self::FIELD)) {
            return true;
        }
        $transition = (string) $form->get(self::FIELD)->getData();
        if ($transition === '') {
            return true;
        }
        $workflow = $this->workflowStates->workflow($resource, $this->name($form));

        $error = null;
        if (!$this->workflowStates->isGranted($workflow->getName(), $transition, $resource)) {
            $error = $this->translator->trans('crudit.workflow.forbidden', [], 'LleCruditBundle');
        } elseif (!$workflow->can($resource, $transition)) {
            $error = $this->unavailable($workflow, $resource, $transition);
        } else {
            try {
                $workflow->apply($resource, $transition);
            } catch (WorkflowLogicException) {
                // A listener of the workflow refused it (transition, entered…)
                $error = $this->unavailable($workflow, $resource, $transition);
            }
        }
        if ($error !== null) {
            $form->get(self::FIELD)->addError(new FormError($error));

            return false;
        }

        return true;
    }

    /**
     * The status of the element as typed, for the page (route of the preview): the current state and the transitions
     * the guards allow, with the reason of those they refuse now (when the guard gives one).
     *
     * @return array{current: string, transitions: list<array<string, mixed>>, blocked: array<string, string>}
     */
    public function preview(FormInterface $form, object $resource): array
    {
        $workflow = $this->workflowStates->workflow($resource, $this->name($form));
        $enabled = $this->enabled($workflow, $resource);

        $transitions = [];
        $blocked = [];
        foreach ($this->candidates($workflow, $resource) as $name => $transition) {
            if (isset($enabled[$name])) {
                $transitions[] = [
                    'value' => $name,
                    'label' => $this->stateLabel($transition->to->place),
                    'attr' => $this->optionAttributes($transition, $resource),
                ];
            } else {
                $blocked[$name] = $this->reason($workflow, $resource, $name) ?? '';
            }
        }

        return ['current' => $this->current($workflow, $resource), 'transitions' => $transitions, 'blocked' => $blocked];
    }

    /**
     * The transitions from the current state that the user may apply (its role), whatever their guard: the choices the
     * field accepts. The guard is evaluated on the element as typed (finishView(), apply()).
     *
     * @return array<string, WorkflowTransition>
     */
    private function candidates(WorkflowInterface $workflow, object $resource): array
    {
        $places = $this->workflowStates->places($workflow, $resource);
        $metadata = $workflow->getMetadataStore();
        $candidates = [];
        foreach ($workflow->getDefinition()->getTransitions() as $transition) {
            $name = $transition->getName();
            // The same name from several places (a state machine): offered once. All its places must be marked.
            if (
                isset($candidates[$name])
                || array_diff($transition->getFroms(), $places) !== []
                || !$this->workflowStates->isGranted($workflow->getName(), $name, $resource)
            ) {
                continue;
            }
            $tos = $transition->getTos();
            $candidates[$name] = new WorkflowTransition(
                $name,
                $this->workflowStates->state($workflow, (string) reset($tos)),
                ($metadata->getTransitionMetadata($transition)['danger'] ?? false) === true,
            );
        }

        return $candidates;
    }

    /**
     * The transitions the guards and the roles allow on the element as it is now (typed)
     *
     * @return array<string, true>
     */
    private function enabled(WorkflowInterface $workflow, object $resource): array
    {
        $enabled = [];
        foreach ($this->workflowStates->view($resource, $workflow->getName())->transitions as $transition) {
            $enabled[$transition->name] = true;
        }

        return $enabled;
    }

    /** "« Planned » is no longer possible.", with the reason of the guard when it gives one */
    private function unavailable(WorkflowInterface $workflow, object $resource, string $transition): string
    {
        $to = '';
        foreach ($workflow->getDefinition()->getTransitions() as $definition) {
            if ($definition->getName() === $transition) {
                $tos = $definition->getTos();
                $to = $this->stateLabel((string) reset($tos));
                break;
            }
        }
        $message = $this->translator->trans('crudit.workflow.not_possible', ['%to%' => $to], 'LleCruditBundle');
        $reason = $this->reason($workflow, $resource, $transition);

        return $reason !== null ? $message . ' ' . $reason : $message;
    }

    /**
     * The reason a guard gives (a TransitionBlocker added by a listener of the project, a translation key or a text),
     * null without one: the expression of a guard (`guard:`) and the marking are not words for the user.
     */
    private function reason(WorkflowInterface $workflow, object $resource, string $transition): ?string
    {
        foreach ($workflow->buildTransitionBlockerList($resource, $transition) as $blocker) {
            if (\in_array($blocker->getCode(), self::TECHNICAL_BLOCKERS, true)) {
                continue;
            }

            return $this->translator->trans($blocker->getMessage(), $blocker->getParameters());
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function optionAttributes(WorkflowTransition $transition, object $resource): array
    {
        $to = $this->stateLabel($transition->to->place);
        $id = method_exists($resource, 'getId') ? $resource->getId() : null;
        $entity = ActionView::labelOf($resource, $id);
        $attributes = ['data-tone' => $transition->to->tone];
        if ($transition->danger) {
            // Confirmed before the save (the dialog of the layout, crudit-confirm)
            $attributes['data-danger'] = '';
            $attributes['data-confirm-text'] = $entity !== ''
                ? $this->translator->trans('crudit.workflow.question_entity', ['%entity%' => $entity, '%state%' => $to], 'LleCruditBundle')
                : $this->translator->trans('crudit.workflow.question', ['%state%' => $to], 'LleCruditBundle');
            $attributes['data-confirm-label'] = $this->translator->trans('crudit.workflow.confirm', [], 'LleCruditBundle');
        }

        return $attributes;
    }

    private function current(WorkflowInterface $workflow, object $resource): string
    {
        return implode(', ', array_map(
            fn (string $place): string => $this->stateLabel($place),
            $this->workflowStates->places($workflow, $resource),
        ));
    }

    private function tone(WorkflowInterface $workflow, object $resource): string
    {
        $places = $this->workflowStates->places($workflow, $resource);

        return $this->workflowStates->state($workflow, $places[0])->tone;
    }

    private function stateLabel(string $place): string
    {
        return $this->translator->trans('wf.state.' . $place);
    }

    private function name(FormInterface $form): string
    {
        return (string) $form->get(self::FIELD)->getConfig()->getOption('attr')['data-crudit-record-status'];
    }
}
