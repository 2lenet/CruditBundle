<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\FormBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Brick\BrickResponse\FlashBrickResponse;
use Lle\CruditBundle\Brick\BrickResponse\RedirectBrickResponse;
use Lle\CruditBundle\Brick\BrickResponse\StatusBrickResponse;
use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Builder\ListLinkQuery;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Form\Type\GroupType;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Security\RoleGrantedTrait;
use Lle\CruditBundle\Service\NavigationStack;
use Lle\CruditBundle\Workflow\RecordStatus;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

class FormFactory extends AbstractBasicBrickFactory
{
    use RoleGrantedTrait;

    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        protected FormFactoryInterface $formFactory,
        protected BrickResponseCollector $brickResponseCollector,
        protected UrlGeneratorInterface $urlGenerator,
        protected PropertyAccessorInterface $propertyAccessor,
        protected NavigationStack $navigationStack,
        protected AuthorizationCheckerInterface $authorizationChecker,
        protected ?RecordStatus $recordStatus = null,
    ) {
        parent::__construct($resourceResolver, $requestStack);
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return get_class($brickConfigurator) === FormConfig::class;
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        /** @var FormConfig $brickConfigurator */
        $resource = $this->getResource($brickConfigurator);

        $form = $this->generateForm($brickConfigurator, $resource);
        $preview = null;
        $locked = null;
        if ($brickConfigurator->isRecord()) {
            // Before the request is read: a field of a section left out is not set to null
            $this->keepSections($form, $brickConfigurator->getCrudConfig()->getShowFormSections());
            $this->recordStatus?->add($form, $brickConfigurator->getCrudConfig(), $resource);
        }
        $this->checkName($form, $brickConfigurator);
        // Checked with the resource, like the template of the form brick: a voter may only grant it for this resource; a
        // refused form is not handled, saved nor previewed (its template does not display it either)
        if ($this->isRoleGranted($brickConfigurator->getRole(), $resource)) {
            // A record that cannot be edited (canEdit(), as the button "Edit" and /edit/{id}): its form, on another
            // page (a tab, a page of the project), is shown disabled with the reason, and not saved
            $locked = $this->lockedReason($brickConfigurator, $resource);
            if ($locked !== null) {
                $this->refuseLocked($form);
            } elseif ($brickConfigurator->isRecord() && $this->getRequest()->attributes->get(RecordStatus::PREVIEW) === true) {
                $preview = $this->preview($form, $resource);
            } else {
                $this->bindRequest($form, $brickConfigurator, $resource);
            }
        }
        $formView = $form->createView();
        if ($locked !== null) {
            $this->disable($formView);
        }
        if ($brickConfigurator->isRecord()) {
            $this->recordStatus?->finishView($formView, $form, $resource);
        }
        /** @var FormConfig $brickConfigurator */
        $view = new BrickView($brickConfigurator);
        $view
            ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/form')
            ->setConfig($brickConfigurator->getConfig($this->getRequest()))
            ->setData([
                'title' => $brickConfigurator->getTitle(),
                'titleCss' => $brickConfigurator->getTitleCss(),
                'form' => $formView,
                'status_preview' => $preview,
                // null: it can be saved; else the reason of the record (domain of the CRUD), '' without one
                'locked' => $locked,
                'translation_domain' => $brickConfigurator->getCrudConfig()->getTranslationDomain(),
                'resource' => $resource,
                'options' => $brickConfigurator->getOptions(),
                'cancel_path' => $brickConfigurator->getCancelPath() ?? $this->getRecordPath($brickConfigurator) ?? $this->getTabCancelPath($brickConfigurator),
                // The form is the record itself (lot 3.3.g): "Discard changes", the buttons disabled without changes, Ctrl+S
                'record' => $brickConfigurator->isRecord(),
                'default_path' => $brickConfigurator->getCrudConfig()->getPath(),
                'back_url' => $this->navigationStack->peek(),
                'columns' => $this->getColumns($brickConfigurator),
                'action' => $this->getAction($brickConfigurator, $form),
                // The bar of the actions and the behaviours of the form (lot 3.2.d)
                'sticky' => $brickConfigurator->isSticky(),
                'save_and_new' => $this->canSaveAndNew($brickConfigurator, $resource) ? ($brickConfigurator->getSaveAndNewLabel() ?? 'crudit.action.save_and_new') : null,
                'client_validation' => $brickConfigurator->isClientValidation(),
                'subject' => $brickConfigurator->getSubject() ?? $this->subjectOf($resource),
                // Sent back with its errors: the changes are not saved yet, and the errors are read again as they are corrected
                'submitted' => $form->isSubmitted() && !$form->isValid(),
                'error_title' => $brickConfigurator->hasMessageError() ? $brickConfigurator->getMessageError() : null,
            ]);

        return $view;
    }

    /**
     * Most fields on a line: those of the FormConfig (checked by setColumns()), else those of the CRUD, 1 to 4 (a
     * grid of 6 columns does not exist). A CRUD of the 1.x that still overrides getCssClassColumnsForm() is refused
     * when the container is built (CssClassColumnsFormPass).
     */
    private function getColumns(FormConfig $brickConfigurator): int
    {
        $columns = $brickConfigurator->getColumns();
        if ($columns !== null) {
            return $columns;
        }
        $crudConfig = $brickConfigurator->getCrudConfig();
        $columns = $crudConfig->getFormColumns();
        if ($columns < 1 || $columns > 4) {
            throw new CruditException(sprintf(
                'The fields per line of a form are 1 to 4, %d given by %s::getFormColumns().',
                $columns,
                $crudConfig::class,
            ));
        }

        return $columns;
    }

    /**
     * @return array<string, mixed>|null the statuses the values typed allow, `['expired' => true]` for a token not valid,
     *                                    null without status in the form
     */
    private function preview(FormInterface $form, object $resource): ?array
    {
        if ($this->recordStatus === null || !$form->has(RecordStatus::FIELD)) {
            return null;
        }
        $form->handleRequest($this->getRequest());
        if (!$form->isSubmitted() || !$this->isTokenValid($form)) {
            // The page expired, told apart from a form without status (null)
            return ['expired' => true];
        }

        return $this->recordStatus->preview($form, $resource);
    }

    /**
     * The CSRF token of the form, as Symfony checked it on the submit (CsrfValidationListener: an error caused by the
     * CsrfToken), so with the token id and the manager of the project (a stateless token, `stateless_token_ids`).
     */
    private function isTokenValid(FormInterface $form): bool
    {
        foreach ($form->getErrors() as $error) {
            if ($error->getCause() instanceof CsrfToken) {
                return false;
            }
        }

        return true;
    }

    /**
     * Why the record of the form cannot be edited (EditAction::lockedReasonOf()), null when it can. Only a form of
     * modification: the record of the route (an id), not a creation nor a form of a sublist (it creates a child).
     */
    private function lockedReason(FormConfig $brickConfig, object $resource): ?string
    {
        if (!$this->getRequest()->attributes->get('id') || $brickConfig->isSublist()) {
            return null;
        }

        return EditAction::lockedReasonOf($resource);
    }

    /**
     * The form of a locked record sent all the same (locked meanwhile, or by hand): nothing is saved, and the answer is an
     * error (409), which Turbo needs to show the page.
     */
    private function refuseLocked(FormInterface $form): void
    {
        $request = $this->getRequest();
        if ($request->isMethod('POST') && $request->request->has($form->getName())) {
            $this->brickResponseCollector->add(new StatusBrickResponse(Response::HTTP_CONFLICT));
        }
    }

    /** Every field disabled, also those of a form built by the project (getForm()), which takes no option */
    private function disable(FormView $view): void
    {
        $view->vars['disabled'] = true;
        foreach ($view->children as $child) {
            $this->disable($child);
        }
    }

    private function bindRequest(FormInterface $form, FormConfig $brickConfig, object $resource): void
    {
        $form->handleRequest($this->getRequest());
        if ($this->getRequest()->getMethod() === 'POST' && $form->isSubmitted()) {
            if ($form->isValid() && ($this->recordStatus === null || $this->recordStatus->apply($form, $resource))) {
                $saveAndNew = $this->getRequest()->request->has('crudit_save_and_new') && $this->canSaveAndNew($brickConfig, $resource);

                if ($brickConfig->getDataSource()->save($resource)) {
                    $this->brickResponseCollector->add(
                        new FlashBrickResponse(FlashBrickResponse::SUCCESS, $brickConfig->getMessageSuccess())
                    );
                }

                // if the new entity is from a sublist, use parent entity id
                if ($brickConfig->isSublist() && $brickConfig->getAssocProperty()) {
                    $resource = $this->propertyAccessor->getValue($resource, $brickConfig->getAssocProperty());
                }

                // "Save and create a new item": the creation form again (the query of the request kept), not the path of
                // the project (success_redirect_path), which was wanted for Save
                $redirectPath = ($saveAndNew ? $this->generateNewPath($brickConfig) : null)
                    ?? $this->getRedirectPath($brickConfig, $resource);
                $this->brickResponseCollector->add(new RedirectBrickResponse($redirectPath));
            } else {
                // The summary of the errors of the template of Crudit (focused, read by the screen reader) says it: no toast
                // on top of it, its title is the message of the project when it has one. A project with a template of its
                // own for the form may not have the summary: it keeps its toast.
                if (null !== $brickConfig->getTemplate()) {
                    $this->addFlash(FlashBrickResponse::ERROR, $brickConfig->getMessageError());
                }
                $this->brickResponseCollector->add(new StatusBrickResponse(Response::HTTP_UNPROCESSABLE_ENTITY));
            }
        }
    }

    /**
     * The record itself, for "Discard changes" of a form that is the record (lot 3.3.g): loaded again, its values saved.
     * Null: another form.
     */
    private function getRecordPath(FormConfig $brickConfig): ?Path
    {
        $id = $this->getRequest()->attributes->get('id');
        if (!$brickConfig->isRecord() || !$id) {
            return null;
        }

        return $brickConfig->getCrudConfig()->getPath(CrudConfigInterface::SHOW, ['id' => $id]);
    }

    /**
     * Only the sections of the form kept on the record (getShowFormSections(), lot 3.3.g): a section is a GroupType
     * and the fields after it, up to the next one; the fields before the first section stay. A name that is not a
     * section of the form is refused: the record would lose a section without a word.
     *
     * @param list<string>|null $sections
     */
    private function keepSections(FormInterface $form, ?array $sections): void
    {
        if (null === $sections) {
            return;
        }
        $groups = [];
        $kept = true;
        foreach ($form->all() as $name => $child) {
            if (GroupType::isSection($child)) {
                $groups[] = (string) $name;
                $kept = \in_array((string) $name, $sections, true);
            }
            if (!$kept) {
                $form->remove((string) $name);
            }
        }
        $unknown = array_diff($sections, $groups);
        if ([] !== $unknown) {
            throw new CruditException(sprintf(
                'getShowFormSections() of %s gives "%s", which is not a section (GroupType) of the form; its sections: "%s".',
                $form->getConfig()->getType()->getInnerType()::class,
                implode('", "', $unknown),
                implode('", "', $groups),
            ));
        }
    }

    /**
     * The form of the record and a form of its tabs (lot 3.3.g) share the page and its request: with the same name,
     * both would be sent together, and saved. Refused: one of them must get another name (getBlockPrefix()). The name
     * of the form of the record is kept in the request (not in this service: a worker serves several requests).
     */
    private function checkName(FormInterface $form, FormConfig $brickConfig): void
    {
        $attributes = $this->getRequest()->attributes;
        $name = $form->getName();
        // In both orders: a project may put the tabs before the form of the record (getShowFormBricks())
        if ($brickConfig->isRecord()) {
            $attributes->set('_crudit_record_form', $name);
            /** @var list<string> $tabs */
            $tabs = $attributes->get('_crudit_tab_forms', []);
            $clash = \in_array($name, $tabs, true);
        } else {
            $attributes->set('_crudit_tab_forms', [...$attributes->get('_crudit_tab_forms', []), $name]);
            $clash = $attributes->get('_crudit_record_form') === $name;
        }
        if ($clash) {
            throw new CruditException(sprintf(
                'The form "%s" of a tab has the name of the form of the record: both would be sent together. Give one of them another name (getBlockPrefix() of its type).',
                $name,
            ));
        }
    }

    /**
     * Cancel in a form of a tab of the record: back to the record, on that tab (the changes are dropped), not to the
     * list. Null: the form is not in a tab, or the project gave its own path (setCancelPath()).
     */
    private function getTabCancelPath(FormConfig $brickConfig): ?Path
    {
        $tab = $brickConfig->getTab();
        $id = $this->getRequest()->attributes->get('id');
        // a form under a sublist cancels to its tab too (the sublist closes it without going there, with JavaScript);
        // another form of a sublist (1.x: not linked to a sublist of its tab) has no cancel
        if (null === $tab || !$id || ($brickConfig->isSublist() && !$brickConfig->isUnderSublist())) {
            return null;
        }

        return Path::new($brickConfig->getCrudConfig()->getPath(CrudConfigInterface::SHOW)->getRoute(), ['id' => $id, 'tab' => $tab]);
    }

    /**
     * "Save and create a new item": offered when the record is created (FormConfig::setSaveAndNew() changes it), never
     * for a form under a sublist, nor without the creation page of the CRUD, nor without the right to create (as the
     * action "Add" of the list). Sent by the button `crudit_save_and_new`, honoured only when it is offered.
     */
    private function canSaveAndNew(FormConfig $brickConfig, object $resource): bool
    {
        $option = $brickConfig->getSaveAndNew();
        if (false === $option || $brickConfig->isRecord() || $brickConfig->isSublist() || ($brickConfig->getOptions()['horizontalForm'] ?? false)) {
            return false;
        }
        if (null === $option && $this->isPersisted($resource)) {
            return false;
        }
        $crudConfig = $brickConfig->getCrudConfig();
        $name = $crudConfig->getName();
        if (
            null !== $name
            && !$this->authorizationChecker->isGranted(sprintf('ROLE_%s_%s', $name, CrudConfigInterface::NEW))
        ) {
            return false;
        }

        return null !== $this->generateNewPath($brickConfig);
    }

    /**
     * The creation form of the CRUD with the query of the request (a creation under a sublist, a prefilled filter…),
     * without the tab of the record nor the marker of an element added under a sublist: the creation page has none. Null: the CRUD has no creation page.
     */
    private function generateNewPath(FormConfig $brickConfig): ?string
    {
        $path = $brickConfig->getCrudConfig()->getPath(CrudConfigInterface::NEW);
        $query = $this->getRequest()->query->all();
        unset($query['tab'], $query[ListLinkQuery::ADDED_PARAM]);
        try {
            return $this->urlGenerator->generate($path->getRoute(), [...$query, ...$path->getParams()]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * A record that exists already (a modification), by its own id: a route of creation may carry an `{id}` (a creation
     * under a parent) without the record being one. Without `getId()`, the id of the route is the only hint.
     */
    private function isPersisted(object $resource): bool
    {
        if (method_exists($resource, 'getId')) {
            return null !== $resource->getId();
        }

        return (bool) $this->getRequest()->attributes->get('id');
    }

    /**
     * The label of a record being modified, for the dialog of leaving with unsaved changes; null for a new record.
     */
    private function subjectOf(object $resource): ?string
    {
        if (!$resource instanceof \Stringable || !$this->isPersisted($resource)) {
            return null;
        }
        $label = trim((string) $resource);

        return '' === $label ? null : $label;
    }

    private function generateForm(FormConfig $brickConfigurator, object $resource): FormInterface
    {
        if ($brickConfigurator->getForm() === null) {
            $formBuilder = $this->formFactory->createBuilder(
                FormType::class,
                $resource,
                ['allow_extra_fields' => true]
            );
            foreach ($brickConfigurator->getFields() as $field) {
                /** @phpstan-ignore-next-line */
                $formBuilder->add($field->getName(), $field->getType(), $field->getOptions());
            }

            return $formBuilder->getForm();
        } else {
            $form = $brickConfigurator->getCrudConfig()->getForm($resource);
            if ($form) {
                return $form;
            }

            /** @var class-string<FormTypeInterface<object>> $formu */
            $formu = $brickConfigurator->getForm();
            return $this->formFactory->create($formu, $resource);
        }
    }

    private function getResource(FormConfig $brickConfigurator): object
    {
        $datasource = $brickConfigurator->getCrudConfig()->getDatasource();

        $resource = null;
        if ($this->getRequest()->attributes->get('id')) {
            $resource = $datasource->get($this->getRequest()->attributes->get('id'));
        } else {
            $resource = $datasource->newInstance();
        }

        if ($resource === null) {
            throw new CruditException('Resource not found');
        }

        if ($brickConfigurator->isSublist()) {
            $subResource = $brickConfigurator->getDataSource()->newInstance();

            if ($brickConfigurator->getAssocProperty()) {
                $this->propertyAccessor->setValue(
                    $subResource,
                    $brickConfigurator->getAssocProperty(),
                    $resource
                );
            }

            $resource = $subResource;
        }

        return $resource;
    }

    private function addFlash(string $type, string $message): void
    {
        $request = $this->getRequest();

        if (method_exists($request->getSession(), "getFlashBag")) {
            $request->getSession()->getFlashBag()->add($type, $message);
        }
    }

    /**
     * A form in a tab of the record is sent to its tab (?tab=<id>): answered with its errors (422), the page shows it,
     * even when the address of the page did not give the tab (opened without ?tab=, or the controller tabs not
     * enabled). Null: the action of the form (the address of the page, or the one given by its type).
     */
    private function getAction(FormConfig $brickConfig, FormInterface $form): ?string
    {
        $tab = $brickConfig->getTab();
        if (null === $tab || '' !== $form->getConfig()->getAction()) {
            return null;
        }
        $request = $this->getRequest();

        // without the marker of an element just added under a sublist: it would open its form again after this one
        return $request->getBaseUrl() . $request->getPathInfo() . '?' . http_build_query(ListLinkQuery::of($request, $tab));
    }

    private function getRedirectPath(FormConfig $brickConfig, mixed $resource): string
    {
        // a form under a sublist: back to the record by default, on its tab, its form open again
        $paths = [$brickConfig->getSuccessRedirectPath()];
        // the record that is its own form: the record again, saved
        if ($brickConfig->isUnderSublist() || $brickConfig->isRecord()) {
            $paths[] = $brickConfig->getCrudConfig()->getPath(CrudConfigInterface::SHOW);
        }
        $paths[] = $brickConfig->getCrudConfig()->getAfterEditPath();
        foreach ($paths as $path) {
            if (null !== $path) {
                return $this->urlGenerator->generate(
                    $path->getRoute(),
                    $this->withTab($brickConfig, $path->getRoute(), array_merge(['id' => $resource->getId()], $path->getParams()))
                );
            }
        }

        return $this->navigationStack->peek()
            ?? $this->urlGenerator->generate($brickConfig->getCrudConfig()->getPath()->getRoute());
    }

    /**
     * A form in a tab of the record, redirected to the record: back to its tab (?tab=<id>), unless the path gives one.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function withTab(FormConfig $brickConfig, string $route, array $params): array
    {
        $tab = $brickConfig->getTab();
        if (null === $tab || isset($params['tab'])) {
            return $params;
        }
        if ($route !== $brickConfig->getCrudConfig()->getPath(CrudConfigInterface::SHOW)->getRoute()) {
            return $params;
        }

        // an element added under a sublist: its form open again for the next one (lot 3.3.c)
        if ($brickConfig->isUnderSublist() && null !== $brickConfig->getAssocProperty()) {
            return [...$params, 'tab' => $tab, ListLinkQuery::ADDED_PARAM => $brickConfig->getAssocProperty()];
        }

        return [...$params, 'tab' => $tab];
    }
}
