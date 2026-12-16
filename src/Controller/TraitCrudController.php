<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Exporter\Exporter;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Routing\AutocompleteAccessRouter;
use Lle\CruditBundle\Service\NavigationStack;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\Exception\InvalidArgumentException as WorkflowInvalidArgumentException;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\Transition;
use Symfony\Contracts\Translation\TranslatorInterface;

trait TraitCrudController
{
    protected CrudConfigInterface $config;

    #[Route('/')]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_INDEX');

        $views = $this->getBrickBuilder()->build($this->config, CrudConfigInterface::INDEX);
        $response = $this->render('@LleCrudit/crud/index.html.twig', ['views' => $views]);

        return $this->getBrickResponseCollector()->handle($request, $response);
    }

    #[Route('/show/{id}')]
    public function show(Request $request, $id): Response
    {
        $resource = $this->getResource($request, false);
        if (!$resource) {
            $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_SHOW');
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_SHOW', $resource);

        $views = $this->getBrickBuilder()->build($this->config, CrudConfigInterface::SHOW);
        $response = $this->render('@LleCrudit/crud/index.html.twig', ['views' => $views]);

        return $this->getBrickResponseCollector()->handle($request, $response);
    }

    #[Route('/edit/{id}')]
    public function edit(Request $request, $id): Response
    {
        $resource = $this->getResource($request, false);
        if (!$resource) {
            $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT');
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT', $resource);

        $locked = $this->editLockedMessage($resource, $this->container->get('translator'));
        if ($locked !== null) {
            $this->addFlash('danger', $locked);
            $show = $this->isGranted('ROLE_' . $this->config->getName() . '_SHOW', $resource);

            return $show
                ? $this->redirectToRoute($this->config->getRootRoute() . '_show', ['id' => $id])
                : $this->redirectToRoute($this->config->getRootRoute() . '_index');
        }

        $views = $this->getBrickBuilder()->build($this->config, CrudConfigInterface::EDIT);
        $response = $this->render('@LleCrudit/crud/index.html.twig', ['views' => $views]);

        return $this->getBrickResponseCollector()->handle($request, $response);
    }

    #[Route('/new')]
    public function new(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_NEW');

        $views = $this->getBrickBuilder()->build($this->config, CrudConfigInterface::NEW);
        $response = $this->render('@LleCrudit/crud/index.html.twig', ['views' => $views]);

        return $this->getBrickResponseCollector()->handle($request, $response);
    }

    #[Route('/delete/{id}', methods: ['POST'])]
    public function delete(Request $request): Response
    {
        if (!$this->isCsrfValid($request)) {
            return $this->redirectInvalidCsrf($request);
        }

        $resource = $this->getResource($request, false);
        if (!$resource) {
            $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_DELETE');
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_DELETE', $resource);

        if (method_exists($resource, 'canDelete')) {
            $check = $resource->canDelete();

            if ($check === false || is_string($check)) {
                $this->addFlash('danger', 'crudit.flash.error.delete');

                return $this->redirectToRoute($this->config->getRootRoute() . "_index");
            }
        }

        $dataSource = $this->config->getDatasource();
        $dataSource->delete($dataSource->getIdentifier($resource));

        $backUrl = NavigationStack::peekFrom($request);

        if ($backUrl && str_contains($backUrl, 'show')) {
            if ($route = $request->attributes->get('_route')) {
                preg_match('/^app_crudit_(.+)_delete$/', $route, $matches);
                if ($matches && array_key_exists(1, $matches)) {
                    // explode is necessary in case your controller is in a subdirectory
                    $parts = explode('_', $matches[1]);
                    $entityName = end($parts);
                    if (str_contains($backUrl, '/' . $entityName . '/')) {
                        return $this->redirectToRoute($this->config->getRootRoute() . '_index');
                    } else {
                        // If we're in a sublist, add the sublist anchor to the url so that it remains in the correct sublist after deletion
                        return $this->redirect($backUrl . '#' . $matches[1] . 's');
                    }
                }
            }
        }

        return $this->redirectToRoute($this->config->getRootRoute() . "_index");
    }

    #[Route('/sort', methods: ['POST'])]
    public function sort(Request $request): JsonResponse
    {
        try {
            $this->denyAccessUnlessCsrfValid($request);
            $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT');
        } catch (AccessDeniedException) {
            return new JsonResponse(['status' => 'ko'], Response::HTTP_FORBIDDEN);
        }

        $sortField = $this->config->getSortableField();
        if ($sortField === null) {
            return new JsonResponse(['status' => 'ko'], Response::HTTP_FORBIDDEN);
        }

        $ids = json_decode($request->getContent(), true);
        if (!$this->isValidSortIds($ids)) {
            return new JsonResponse(['status' => 'ko'], Response::HTTP_BAD_REQUEST);
        }

        // a voter can refuse to edit some of the entities: nothing is saved then
        $dataSource = $this->config->getDatasource();
        try {
            foreach ($ids as $id) {
                $entity = $dataSource->get($id);
                if ($entity !== null) {
                    $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT', $entity);
                }
            }
        } catch (AccessDeniedException) {
            return new JsonResponse(['status' => 'ko'], Response::HTTP_FORBIDDEN);
        }

        $dataSource->applySort($ids, $sortField);

        return new JsonResponse(['status' => 'ok']);
    }

    #[Route('/autocomplete')]
    public function autocomplete(Request $request): Response
    {
        $this->denyAccessUnlessAutocompleteGranted($request);

        $dataSource = $this->config->getDatasource();
        $res = [];
        $offset = min(max(0, $request->query->getInt('offset')), AutocompleteLimits::MAX_OFFSET);
        $limit = $request->query->getInt('limit');
        $limit = $limit > 0 ? min($limit, AutocompleteLimits::MAX_LIMIT) : AutocompleteLimits::DEFAULT_LIMIT;
        $query = $this->getAutocompleteQueryTerm($request);

        $rqParams = new DatasourceParams(
            $limit,
            $offset,
            []
        );
        $nbItems = $dataSource->autocompleteCountQuery($query);

        $items = $dataSource->autocompleteQuery(
            $query,
            $this->config->getDefaultAutocompleteSort() ?? $this->config->getDefaultSort(),
            $rqParams
        );

        foreach ($items as $item) {
            $res[] = [
                "id" => $item->getId(),
                "text" => (string)$item,
            ];
        }

        return new JsonResponse(
            [
                "total_count" => $nbItems,
                "next_offset" => $offset + $limit,
                "incomplete_results" => false,
                "items" => $res,
            ]
        );
    }

    #[Route('/editdata/{id}', methods: ['POST'])]
    public function editdata(string $id, Request $request, TranslatorInterface $translator, ValidatorInterface $validator): Response
    {
        try {
            $this->denyAccessUnlessCsrfValid($request);

            $dataSource = $this->config->getDatasource();

            $data = json_decode($request->request->get("data", "{}"), true);

            $item = $this->getResource($request, false);

            if ($item) {
                $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT', $item);
            } else {
                $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT');
            }

            if (!$item || !is_array($data)) {
                return new JsonResponse([
                    "status" => "ko",
                    "message" => $translator->trans("crudit.flash.error.eip.bad_request", [], "LleCruditBundle"),
                ], Response::HTTP_BAD_REQUEST);
            }

            // canEdit() of the resource, as the button "Edit" (EditAction)
            $locked = $this->editLockedMessage($item, $translator);
            if ($locked !== null) {
                return new JsonResponse([
                    "status" => "ko",
                    "message" => $locked,
                ], Response::HTTP_FORBIDDEN);
            }

            $this->denyAccessUnlessEipGranted($request, $item, $data);

            $dataSource->fillFromData($item, $data, $request->query->all());
            $errors = $validator->validate($item);

            if (count($errors) > 0) {
                $message = '';
                foreach ($errors as $error) {
                    $message .= $error->getMessage() . ' ';
                }

                return new JsonResponse([
                    "status" => "ko",
                    "message" => $message,
                ], Response::HTTP_BAD_REQUEST);
            }

            if (!$dataSource->save($item)) {
                return new JsonResponse([
                    "status" => "ko",
                    "message" => $translator->trans("crudit.flash.error.eip.generic", [], "LleCruditBundle"),
                ], Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse([
                "status" => "ok",
                "fieldsToUpdate" => $this->config->fieldsToUpdate($id),
                'eipToUpdate' => $this->config->eipToUpdate($id),
            ]);
        } catch (AccessDeniedException $e) {
            return new JsonResponse([
                "status" => "ko",
                "message" => $translator->trans("crudit.flash.error.eip.access_denied", [], "LleCruditBundle"),
            ], Response::HTTP_FORBIDDEN);
        } catch (\Exception $e) {
            $this->getLogger()?->warning(
                'Edit in place failed on route "{route}": {message}',
                [
                    'route' => $request->attributes->get('_route'),
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ],
            );

            return new JsonResponse([
                "status" => "ko",
                "message" => $translator->trans("crudit.flash.error.eip.generic", [], "LleCruditBundle"),
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    #[Route('/export')]
    public function export(
        Request $request,
        FilterState $filterState,
        Exporter $exporter,
        ResourceResolver $resolver,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EXPORT');

        $datasource = $this->config->getDatasource();
        $dsParams = $this->config->getDatasourceParams($request);

        $format = $request->query->get("format", "csv");
        $params = $this->config->getExportParams($format);

        // refused before loading anything
        if ($params->getMaxRows() > 0 && $datasource->count($dsParams) > $params->getMaxRows()) {
            return $this->exportLimitResponse($request);
        }

        // we request all of the filtered resources, so no limit
        $dsParams->setLimit(0);
        // Get all ressources i.e ask export on page 2 you also need the results from page 1
        $dsParams->setOffset(0);
        $resources = $datasource->list($dsParams);

        $fields = $this->config->getFields(CrudConfigInterface::EXPORT);
        if (empty($fields)) {
            $fields = $this->config->getFields(CrudConfigInterface::INDEX);
        }

        $generator = function () use ($resources, $datasource, $fields, $resolver) {
            foreach ($resources as $resource) {
                yield ($resolver->resolve($resource, $fields, $datasource));
            }
        };

        $totals = [];
        $totalFields = $resolver->filterTotalFields($this->config->getTotalFields());
        if (count($totalFields) > 0) {
            $dsParams = $this->config->getDatasourceParams($request);
            $dsParams->setCount($this->config->getDatasource()->count($dsParams));
            /** @var array $totalByField */
            $totalByField = $this->config->getDatasource()->getTotals($dsParams, $totalFields);

            $i = 0;
            $fieldViews = [];
            foreach ($totalFields as $field) {
                $i++;

                $fieldView = new FieldView($field['field'], $totalByField[$i]);
                $fieldView->setOptions($field['field']->getOptions());

                $totals[] = [
                    'field' => $fieldView,
                    'total' => $totalByField[$i]
                ];
            }
        }

        try {
            $path = $exporter->export(
                $generator(),
                $format,
                $params,
                $totals,
            );
        } catch (ExportLimitException) {
            return $this->exportLimitResponse($request);
        }

        $response = new BinaryFileResponse($path);
        $response->deleteFileAfterSend();

        $filename = $params->getFilename() ?? 'export';
        $disposition = HeaderUtils::makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename . '_' . (new \DateTime())->format('YmdHis') . $exporter->getFileExtension($format),
        );
        $response->headers->set('Content-Disposition', $disposition);

        $contentType = $exporter->getContentType($format);
        $response->headers->set('Content-Type', $contentType);

        return $response;
    }

    private function exportLimitResponse(Request $request): Response
    {
        $this->addFlash('danger', 'crudit.flash.error.export_limit');

        return $this->redirectToReferrer($request, $this->generateUrl($this->config->getRootRoute() . '_index'));
    }

    #[Route('/workflow/{id}', methods: ['POST'])]
    public function workflowTransition(Request $request, Registry $wfRegistry, $id): Response
    {
        if (!$this->isCsrfValid($request)) {
            return $this->redirectInvalidCsrf($request);
        }

        $transition = $request->query->getString("transition");
        $workflowName = $request->query->getString("name");
        if ($transition === '' || $workflowName === '') {
            throw $this->createNotFoundException();
        }
        $role = "ROLE_" . strtoupper($workflowName) . "_WF_" . str_replace("-", "_", strtoupper($transition));
        // checked before loading the resource, so that the response does not tell whether the id exists
        $this->denyAccessUnlessGranted($role);

        $dataSource = $this->config->getDatasource();
        $item = $dataSource->get($id);
        if (!$item) {
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }
        // checked again with the resource, so that a voter can refuse the transition for this object
        $this->denyAccessUnlessGranted($role, $item);

        try {
            $workflow = $wfRegistry->get($item, $workflowName);
        } catch (WorkflowInvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        // can() is also false for an unknown transition: check it first to answer 404 to a forged link
        // rather than the "impossible transition" flash
        $exists = array_any(
            $workflow->getDefinition()->getTransitions(),
            fn(Transition $t) => $t->getName() === $transition
        );
        if (!$exists) {
            throw $this->createNotFoundException();
        }

        if ($workflow->can($item, $transition)) {
            $workflow->apply($item, $transition);
            $dataSource->save($item);
        } else {
            $this->addFlash('danger', 'crudit.flash.error.workflow_transition');
        }

        return $this->redirectToReferrer($request);
    }

    protected function getSortMaxIds(): int
    {
        return 500;
    }

    /**
     * A list of distinct ids, at most getSortMaxIds(), each one an int or a non empty string.
     */
    private function isValidSortIds(mixed $ids): bool
    {
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > $this->getSortMaxIds()) {
            return false;
        }

        return array_all($ids, fn(mixed $id) => is_int($id) || (is_string($id) && $id !== ''))
            && count(array_unique($ids)) === count($ids);
    }

    /**
     * Checks the "crudit" CSRF token, sent in the "_token" field of a form or in the "X-CSRF-Token" header.
     * Protected so that a project which overrides a route (delete...) can call it.
     */
    protected function denyAccessUnlessCsrfValid(Request $request): void
    {
        if (!$this->isCsrfValid($request)) {
            // AccessDeniedException (403), not InvalidCsrfTokenException: that one is an AuthenticationException,
            // which the firewall turns into a redirection to the login page
            throw new AccessDeniedException('Invalid CSRF token.');
        }
    }

    private function isCsrfValid(Request $request): bool
    {
        $token = $request->request->get('_token') ?? $request->headers->get('X-CSRF-Token');

        return is_string($token) && $this->isCsrfTokenValid('crudit', $token);
    }

    /**
     * Page routes (delete, workflow): an expired token (tab opened before a new login...) gives a message
     * rather than a bare 403 page, on the previous page (show, sublist...), or else on the list.
     */
    private function redirectInvalidCsrf(Request $request): RedirectResponse
    {
        $this->addFlash('danger', 'crudit.flash.error.csrf');

        return $this->redirectToReferrer($request, $this->generateUrl($this->config->getRootRoute() . '_index'));
    }

    /**
     * Three ways to be allowed, one per use of the autocomplete:
     * - form fields, filters...: the route was noted in session when its URL was generated by the router
     *   during a request of the user (see AutocompleteAccessRouter), and stays allowed for the whole session,
     *   as long as the user and their roles do not change;
     * - multiple search: ROLE_<CRUD>_SHOW, since each result leads to the show page
     *   (the template only displays the entities the user has this role for);
     * - ROLE_<CRUD>_INDEX: the user can already see the list.
     * Roles are checked without resource.
     *
     * In an action of your own, two limits:
     * - the route is noted only if its name ends with "_autocomplete" and its URL is generated by the router;
     * - the roles checked are those of the CRUD of $this->config, whatever the entities your action returns.
     */
    protected function denyAccessUnlessAutocompleteGranted(Request $request): void
    {
        $token = $this->container->has('security.token_storage')
            ? $this->container->get('security.token_storage')->getToken()
            : null;
        // Localized routes: "_route" has the locale suffix, the name given to the router is "_canonical_route".
        $routes = array_filter([
            $request->attributes->get('_canonical_route'),
            $request->attributes->get('_route'),
        ], is_string(...));

        foreach ($routes as $route) {
            if (AutocompleteAccessRouter::isNoted($request, $route, $token)) {
                return;
            }
        }

        if ($this->isGranted('ROLE_' . $this->config->getName() . '_INDEX')) {
            return;
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_SHOW');
    }

    /**
     * Search term limited to AutocompleteLimits::MAX_LENGTH characters and AutocompleteLimits::MAX_WORDS words.
     */
    private function getAutocompleteQueryTerm(Request $request): string
    {
        $query = mb_substr(trim((string)$request->query->get('q', '')), 0, AutocompleteLimits::MAX_LENGTH);
        $words = array_filter(explode(' ', $query), fn(string $word) => $word !== '');

        return implode(' ', array_slice($words, 0, AutocompleteLimits::MAX_WORDS));
    }

    /**
     * Why the record cannot be edited (EditAction::lockedReasonOf(), the rule of the button "Edit"), translated as the
     * button translates it: the reason of the record in the domain of the CRUD, the message of Crudit without one.
     * Null: it can be edited.
     */
    private function editLockedMessage(object $resource, TranslatorInterface $translator): ?string
    {
        $reason = EditAction::lockedReasonOf($resource);
        if ($reason === null) {
            return null;
        }

        return $reason === ''
            ? $translator->trans('crudit.flash.error.edit_locked', [], 'LleCruditBundle')
            : $translator->trans($reason, [], $this->config->getTranslationDomain());
    }

    private function getResource(Request $request, $allowCreate = true): ?object
    {
        $dataSource = $this->config->getDatasource();
        $resource = null;

        if ($request->attributes->get("id")) {
            $resource = $dataSource->get($request->attributes->get("id"));
        } elseif ($allowCreate) {
            $resource = $dataSource->newInstance();
        }

        return $resource;
    }

    /**
     * Replays server side the checks done by the field templates before displaying an edit in place:
     * the field must be declared in CrudConfigInterface::getEipFields(),
     * and its role, editRole and editableIf must be satisfied for the current user and resource.
     */
    private function denyAccessUnlessEipGranted(Request $request, object $item, array $data): void
    {
        $eipFields = $this->config->getEipFields();
        $strict = (bool)$this->getParameter('lle_crudit.eip_strict');

        foreach (array_keys($data) as $key) {
            if ($key === 'id') {
                continue;
            }

            $fields = array_filter(
                $eipFields,
                fn(Field $field) => $field->getEditInPlace()
                    && in_array($key, [$field->getId(), $field->getName()], true)
            );

            if (array_filter($fields, fn(Field $field) => $this->isEipGranted($field, $item))) {
                continue;
            }

            $this->getLogger()?->warning(
                'Edit in place of "{field}" {outcome} on route "{route}": {reason}.',
                [
                    'field' => $key,
                    'outcome' => $strict ? 'refused' : 'allowed because lle_crudit.eip_strict is false',
                    'route' => $request->attributes->get('_route'),
                    'reason' => $fields
                        ? 'role, editRole or editableIf not satisfied'
                        : sprintf('not declared in %s::getEipFields()', get_class($this->config)),
                ]
            );

            if ($strict) {
                throw new AccessDeniedException(sprintf('Field "%s" is not editable in place.', $key));
            }
        }
    }

    private function isEipGranted(Field $field, object $item): bool
    {
        $editRole = $field->getOptions()['editRole'] ?? null;
        $editableIf = $field->getEditableIf();

        return ($field->getRole() === null || $this->isGranted($field->getRole()))
            && (!$editRole || $this->isGranted($editRole, $item))
            && (!$editableIf || $editableIf($item));
    }

    protected function redirectToReferrer(Request $request, string $default = "/"): RedirectResponse
    {
        $url = NavigationStack::peekFrom($request) ?? $default;

        return $this->redirect($url);
    }
}
