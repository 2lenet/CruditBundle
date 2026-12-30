<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Controller;

use Lle\CruditBundle\Action\ActionView;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Exception\ExporterException;
use Lle\CruditBundle\Exporter\DownloadCookie;
use Lle\CruditBundle\Exporter\Exporter;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Resolver\FieldResolver;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Routing\AutocompleteAccessRouter;
use Lle\CruditBundle\Service\NavigationStack;
use Lle\CruditBundle\Twig\EditInPlaceExtension;
use Lle\CruditBundle\Workflow\PreviewChanges;
use Lle\CruditBundle\Workflow\RecordStatus;
use Lle\CruditBundle\Workflow\WorkflowStates;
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
use Symfony\Component\Workflow\Exception\LogicException as WorkflowLogicException;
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

        // The record that is its own form (lot 3.3.g), when the user may edit it; else read, with the reason (ShowFactory)
        $editable = $this->getShowMode()->resolve($this->config, $resource)->editable;
        $page = $editable ? CrudConfigInterface::SHOW_FORM : CrudConfigInterface::SHOW;
        // The form of the record sent to a record that is read now (locked meanwhile: a colleague changed its status):
        // nothing is saved, it is said, and the answer is an error (409), the record read with its reason
        $locked = !$editable && $request->isMethod('POST') && $request->request->has('_crudit_record');
        if ($locked) {
            $this->addFlash('danger', 'crudit.flash.error.record_locked');
        }
        $views = $this->getBrickBuilder()->build($this->config, $page);
        $response = $this->render('@LleCrudit/crud/index.html.twig', ['views' => $views]);
        $response = $this->getBrickResponseCollector()->handle($request, $response);
        // A brick that answers a redirect keeps it: a 409 would break it
        if ($locked && !$response->isRedirection()) {
            $response->setStatusCode(Response::HTTP_CONFLICT);
        }

        return $response;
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
                        // From a sublist: back to the record, in the tab it was in (?tab=<id> of the page sent from)
                        return $this->redirect(self::withTabOf($request, $backUrl));
                    }
                }
            }
        }

        return $this->redirectToRoute($this->config->getRootRoute() . "_index");
    }

    /**
     * The address of the record with the tab of the page the request comes from (its Referer, the address kept up to
     * date by the tabs: ?tab=<id>), when it is the same record.
     */
    private static function withTabOf(Request $request, string $backUrl): string
    {
        $referer = (string) $request->headers->get('referer');
        parse_str((string) parse_url($referer, \PHP_URL_QUERY), $query);
        $tab = $query['tab'] ?? null;
        if (!\is_string($tab) || '' === $tab || parse_url($referer, \PHP_URL_PATH) !== parse_url($backUrl, \PHP_URL_PATH)) {
            return $backUrl;
        }
        parse_str((string) parse_url($backUrl, \PHP_URL_QUERY), $backQuery);
        $path = (string) strtok($backUrl, '?#');

        return $path . '?' . http_build_query([...$backQuery, 'tab' => $tab]);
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

    /**
     * Edition in place of a value (Field::setEditable(), controller inline-edit): POST `data`, a JSON object
     * {field: value}. Answers {status, message, html, fieldsToUpdate}: `html` is the field rendered again for the saved
     * element (the formatted value, in the locale of the request: the page shows what the server holds), `message` the
     * text of the toast, `fieldsToUpdate` the HTML of other cells (CrudConfig::fieldsToUpdate()). An error: status ko,
     * the message of the validator (or the generic one), HTTP 4xx; the value is not saved.
     */
    #[Route('/editdata/{id}', methods: ['GET', 'POST'])]
    public function editdata(
        string $id,
        Request $request,
        TranslatorInterface $translator,
        ValidatorInterface $validator,
        FieldResolver $fieldResolver,
        EditInPlaceExtension $eip,
    ): Response {
        try {
            $dataSource = $this->config->getDatasource();

            // GET: the control of an editor that is built by the server (a choice, an entity), see eipControl()
            if ($request->isMethod('GET')) {
                return $this->eipControl($request, $fieldResolver, $translator, $eip);
            }

            // The token of the editors (EditInPlaceExtension gives it to the cell), checked before the element is loaded
            $token = (string) $request->request->get('_token');
            if (!$this->isCsrfTokenValid(EditInPlaceExtension::TOKEN_ID, $token)) {
                return new JsonResponse([
                    "status" => "ko",
                    "message" => $translator->trans("crudit.eip.expired", [], "LleCruditBundle"),
                ], Response::HTTP_FORBIDDEN);
            }

            // One field at a time: {"<field>": <value>}
            $data = json_decode((string) $request->request->get("data", "{}"), true);
            $item = $this->eipResource($request);

            if (!$item || !is_array($data) || count($data) !== 1) {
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

            // The same rights as the editor that was shown: a field that is not editable in place, locked by
            // setEditableIf() or by editRole, is not written by a hand-made request either
            $name = (string) array_key_first($data);
            $field = $this->eipAllowedField($name, $item, $fieldResolver, $request, $eip);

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

            // The field as the page shows it now: the one of the list or of the record, else a field of the same name
            $label = $translator->trans($field->getLabel(), [], $this->config->getTranslationDomain());
            $entity = ActionView::labelOf($item, $id);

            return new JsonResponse([
                "status" => "ok",
                "message" => $translator->trans(
                    $entity !== '' ? 'crudit.eip.saved_entity' : 'crudit.eip.saved',
                    ['%label%' => $label, '%entity%' => $entity],
                    'LleCruditBundle',
                ),
                "html" => $fieldResolver->resolveView($field, $item, $dataSource, $this->config)->getValue(),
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

    /**
     * The element edited in place, never a new one, once its ROLE_<CRUD>_EDIT is granted with the element (a voter may
     * decide). For an unknown id, the role alone: the answer does not tell a user without the role that it is unknown.
     *
     * @throws AccessDeniedException
     */
    private function eipResource(Request $request): ?object
    {
        $item = $this->getResource($request, false);
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT', $item);

        return $item;
    }

    /**
     * GET editdata/{id}?control=choice|entity&field=<name>: the list with search of the editor of a field, rendered for
     * this element (field/_eip_choice.html.twig, _eip_entity.html.twig): its choices, the current one selected. Asked
     * when the editor is opened, so that a table does not carry it in each cell. The rights of the edition apply.
     */
    private function eipControl(Request $request, FieldResolver $fieldResolver, TranslatorInterface $translator, EditInPlaceExtension $eip): Response
    {
        $type = (string) $request->query->get('control');
        $item = $this->eipResource($request);
        $name = (string) $request->query->get('field');
        if (!in_array($type, ['choice', 'entity'], true) || !$item || $name === '') {
            return new JsonResponse([
                'status' => 'ko',
                'message' => $translator->trans('crudit.flash.error.eip.bad_request', [], 'LleCruditBundle'),
            ], Response::HTTP_BAD_REQUEST);
        }

        $locked = $this->editLockedMessage($item, $translator);
        if ($locked !== null) {
            return new JsonResponse(['status' => 'ko', 'message' => $locked], Response::HTTP_FORBIDDEN);
        }

        $field = $this->eipAllowedField($name, $item, $fieldResolver, $request, $eip);
        $view = $fieldResolver->resolveView($field, $item, $this->config->getDatasource(), $this->config);

        return new JsonResponse([
            'status' => 'ok',
            'html' => $this->renderView('@LleCrudit/field/_eip_' . $type . '.html.twig', [
                'view' => $view,
                'resource' => $view->getResource(),
                'value' => $view->getRawValue(),
                'options' => $view->getOptions(),
            ]),
        ]);
    }

    /**
     * The field that this request edits, if the user may edit it in this element: the first field declared by
     * CrudConfigInterface::getEipFields() that has this name (or this id) and that its role, `editRole` and
     * `setEditableIf()` allow. A field that this CRUD does not declare is accepted only with the scope that the cell
     * signed (EditInPlaceExtension::scope(), bound to the address of this element and to the field, for some hours): the
     * fields of a sublist are declared on the parent CRUD, and the request goes to the CRUD of the element. The scope
     * tells that parent CRUD: the field is found again in its sublists, with the same checks (sublistFields()). Without
     * it (a template of the project that calls crudit_eip() out of a sublist), `editRole` is the one of the signature and
     * `setEditableIf()` was checked at the rendering only. Else, nothing is made up from the name of the request, and the
     * refusal is logged with its reason. With `lle_crudit.eip_strict: false` (a project that migrates), the refusal is
     * only logged: the field is accepted.
     *
     * @throws AccessDeniedException
     */
    private function eipAllowedField(
        string $name,
        object $item,
        FieldResolver $fieldResolver,
        Request $request,
        EditInPlaceExtension $eip,
    ): Field {
        $fields = array_filter(
            $this->config->getEipFields(),
            static fn (Field $field): bool => $field->getEditInPlace() && in_array($name, [$field->getName(), $field->getId()], true),
        );
        $scope = null;
        if ($fields === []) {
            $scope = $eip->verifyScope((string) ($request->request->get('_scope') ?? $request->query->get('scope')), $request->getPathInfo(), $name);
            if (($scope['sublistOwner'] ?? null) !== null) {
                $fields = $this->sublistFields($scope['sublistOwner'], $name, $item);
            }
        }
        foreach ($fields as $field) {
            $editRole = $field->getOptions()['editRole'] ?? null;
            $view = $fieldResolver->resolveView($field, $item, $this->config->getDatasource(), $this->config);
            if (
                $view->isEditable($item)
                && ($field->getRole() === null || $this->isGranted($field->getRole()))
                && (!$editRole || $this->isGranted($editRole, $item))
            ) {
                return $field;
            }
        }
        if ($fields !== []) {
            $this->refuseEip($name, $request, 'role, editRole or editableIf not satisfied');

            return reset($fields);
        }

        if (($scope['sublistOwner'] ?? null) !== null) {
            $this->refuseEip($name, $request, sprintf('not found in the sublists of %s', $scope['sublistOwner']));
        } elseif ($scope === null) {
            $this->refuseEip($name, $request, sprintf('not declared in %s::getEipFields(), no valid scope', get_class($this->config)));
        } elseif ($scope['role'] && !$this->isGranted($scope['role'], $item)) {
            $this->refuseEip($name, $request, 'editRole not satisfied');
        }

        return Field::new($name)->setEditInPlace(true);
    }

    /**
     * The fields of this name, editable in place, in the sublists that another CRUD (or this one) declares for this
     * kind of element.
     *
     * @return Field[]
     */
    private function sublistFields(string $owner, string $name, object $item): array
    {
        $config = $this->getConfigProvider()?->get($owner);
        $fields = [];
        foreach ($config?->getBrickConfigs() ?? [] as $brickConfigs) {
            foreach ($brickConfigs as $brickConfig) {
                foreach (array_merge([$brickConfig], $brickConfig->getChildren()) as $brick) {
                    if ($brick instanceof SublistConfig && is_a($item, $brick->getDatasource()->getClassName())) {
                        foreach ($brick->getFields() as $field) {
                            if ($field->getEditInPlace() && $field->getName() === $name) {
                                // the cell rendered again after the save is signed as the first one
                                $fields[] = $field->setSublistOwner($owner);
                            }
                        }
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * @throws AccessDeniedException unless `lle_crudit.eip_strict` is false
     */
    private function refuseEip(string $name, Request $request, string $reason): void
    {
        $strict = (bool) $this->getParameter('lle_crudit.eip_strict');
        $this->getLogger()?->warning('Edit in place of "{field}" {outcome} on route "{route}": {reason}.', [
            'field' => $name,
            'outcome' => $strict ? 'refused' : 'allowed because lle_crudit.eip_strict is false',
            'route' => $request->attributes->get('_route'),
            'reason' => $reason,
        ]);

        if ($strict) {
            throw $this->createAccessDeniedException(sprintf('Field "%s" is not editable in place.', $name));
        }
    }

    #[Route('/export')]
    public function export(
        Request $request,
        FilterState $filterState,
        Exporter $exporter,
        ResourceResolver $resolver,
        TranslatorInterface $translator,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EXPORT');

        // only the formats the action offers (an old link, a format of a project that this list does not choose)
        $format = (string) $request->query->get("format", "csv");
        if (!in_array($format, $this->exportFormats($exporter), true)) {
            return $this->exportFailed($request, $translator);
        }

        $datasource = $this->config->getDatasource();
        $dsParams = $this->config->getDatasourceParams($request);

        $params = $this->config->getExportParams($format);

        // refused before loading anything
        if ($params->getMaxRows() > 0 && $datasource->count($dsParams) > $params->getMaxRows()) {
            return $this->exportFailed($request, $translator, 'crudit.flash.error.export_limit');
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
            return $this->exportFailed($request, $translator, 'crudit.flash.error.export_limit');
        } catch (ExporterException) {
            return $this->exportFailed($request, $translator);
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

        // The dialog of the export waits for this cookie: the file is made, the download begins
        DownloadCookie::attach($request, $response);

        return $response;
    }

    /**
     * The formats that the page offers: those of every action of the list that points to the route of the export,
     * whatever its key (the skeleton adds the actions of a project with a numeric key; a list may have two buttons with
     * different formats), in a dropdown too, and that the user may use (the role of the button: a format of a button
     * reserved to ROLE_ADMIN is not asked by the URL by a user who only has the role EXPORT). An action with only an
     * URL (setUrl()) has no route: it is not looked at. No such action at all: the formats of the bundle. Some, but none that this user may use: no format.
     *
     * @return list<string>
     */
    private function exportFormats(Exporter $exporter): array
    {
        return $exporter->resolveActionsFormats(
            $this->config->getListActions(),
            $this->config->getPath(CrudConfigInterface::EXPORT)->getRoute(),
            fn (string $role): bool => $this->isGranted($role),
        );
    }

    /**
     * An export that could not be made. From the dialog (the request has a `download_token`) the answer goes into a hidden
     * frame: a small page, status 422, whose element `data-crudit-export-error` holds the message that the dialog shows.
     * A redirection with a flash would load the whole list in the frame, and that render would use the flash up. From a
     * link: the flash message on the list.
     */
    private function exportFailed(Request $request, TranslatorInterface $translator, string $message = 'crudit.flash.error.export'): Response
    {
        if (DownloadCookie::token($request) === null) {
            $this->addFlash('danger', $message);

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }

        $message = htmlspecialchars($translator->trans($message, [], 'LleCruditBundle'), ENT_QUOTES);
        $response = new Response(
            '<!DOCTYPE html><html lang="' . htmlspecialchars($request->getLocale(), ENT_QUOTES) . '"><head><meta charset="utf-8">'
            . '<title>' . $message . '</title></head><body><p data-crudit-export-error>' . $message . '</p></body></html>',
            Response::HTTP_UNPROCESSABLE_ENTITY,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * Applies a transition of a workflow (field/workflow.html.twig, controller workflow): POST with its CSRF token
     * (crudit_workflow_<workflow>_<id>), the workflow `name` and the `transition`. Checked: the role
     * ROLE_<WORKFLOW>_WF_<TRANSITION> with the element as subject (a voter of the project decides the perimeter) and
     * the guards (can()). The roles of a screen (Field::setRole(), ROLE_<CRUD>_SHOW…) are rules of display: the
     * status may be changed wherever it is displayed.
     * Asked in JSON, it answers the message and the HTML of the status (field/workflow.html.twig rendered for the
     * element, wherever it was displayed: list, record, sublist, template of the project); `field` only names the
     * copies to replace in the page. Else a flash and back to the page.
     * On the record of a CRUD in mode form (lot 3.3.g), `record_mode` is the mode shown (form or read): if the transition
     * changes it (the record locked, or open again), the answer says `reload` and the message is a flash, shown by the
     * page loaded again.
     */
    #[Route('/workflow/{id}', methods: ['POST'])]
    public function workflowTransition(
        Request $request,
        WorkflowStates $workflowStates,
        TranslatorInterface $translator,
        string $id,
    ): Response {
        $json = $request->getPreferredFormat() === 'json';
        $fail = function (string $message, int $status) use ($json, $request, $translator): Response {
            $message = $translator->trans($message, [], 'LleCruditBundle');
            if ($json) {
                return new JsonResponse(['status' => 'ko', 'message' => $message], $status);
            }
            $this->addFlash('danger', $message);

            return $this->redirectToReferrer($request);
        };

        // The CSRF token is checked before the element is loaded, so an unknown id gets the same 403 as a known one (no
        // 404 that would tell which ids exist). Its name holds the workflow and the id: the token of intervention 12 is
        // not valid for invoice 12.
        $name = (string) $request->request->get('name');
        if (!$this->isCsrfTokenValid('crudit_workflow_' . $name . '_' . $id, (string) $request->request->get('_token'))) {
            return $fail('crudit.workflow.expired', Response::HTTP_FORBIDDEN);
        }

        $dataSource = $this->config->getDatasource();
        $item = $dataSource->get($id);
        if ($item === null) {
            return $fail('crudit.flash.error.resource_not_found', Response::HTTP_NOT_FOUND);
        }

        $transition = (string) $request->request->get('transition');
        if ($transition === '') {
            return $fail('crudit.workflow.unavailable', Response::HTTP_CONFLICT);
        }

        try {
            $workflow = $workflowStates->workflow($item, $name);
        } catch (\InvalidArgumentException) {
            return $fail('crudit.workflow.error', Response::HTTP_BAD_REQUEST);
        }

        if (!$workflowStates->isGranted($workflow->getName(), $transition, $item)) {
            return $fail('crudit.workflow.forbidden', Response::HTTP_FORBIDDEN);
        }

        // Without state, can() would put the element in the initial place (Workflow::getMarking())
        if ($workflowStates->places($workflow, $item) === [] || !$workflow->can($item, $transition)) {
            return $fail('crudit.workflow.unavailable', Response::HTTP_CONFLICT);
        }

        $label = fn (object $subject): string => implode(', ', array_map(
            fn (string $place): string => $translator->trans('wf.state.' . $place),
            $workflowStates->places($workflow, $subject),
        ));
        $from = $label($item);
        try {
            $workflow->apply($item, $transition);
        } catch (WorkflowLogicException) {
            // A listener of the workflow (transition, entered…) refused it, or another user changed the status between
            // can() and apply() (NotEnabledTransitionException)
            return $fail('crudit.workflow.unavailable', Response::HTTP_CONFLICT);
        }
        if (!$dataSource->save($item)) {
            return $fail('crudit.workflow.error', Response::HTTP_BAD_REQUEST);
        }

        $entity = ActionView::labelOf($item, $id);
        $parameters = ['%entity%' => $entity, '%from%' => $from, '%to%' => $label($item)];
        $message = $translator->trans(
            $entity !== '' ? 'crudit.workflow.success_entity' : 'crudit.workflow.success',
            $parameters,
            'LleCruditBundle',
        );

        if (!$json) {
            $this->addFlash('success', $message);

            return $this->redirectToReferrer($request);
        }

        $reload = false;
        $recordMode = (string) $request->request->get('record_mode');
        if (\in_array($recordMode, [CrudConfigInterface::SHOW_MODE_FORM, CrudConfigInterface::SHOW_MODE_READ], true)) {
            $editable = $this->getShowMode()->resolve($this->config, $item, true)->editable;
            $reload = $editable !== ($recordMode === CrudConfigInterface::SHOW_MODE_FORM);
        }
        // The record changes mode: the message is a flash of the page loaded again
        if ($reload) {
            $this->addFlash('success', $message);
        }

        return new JsonResponse([
            'status' => 'ok',
            'reload' => $reload,
            'message' => $message,
            'html' => $this->renderView('@LleCrudit/field/workflow.html.twig', [
                'resource' => $item,
                'value' => null,
                'options' => ['name' => $workflow->getName()],
                'view' => ['config' => $this->config, 'field' => ['name' => (string) $request->request->get('field')]],
            ]),
        ]);
    }

    #[Route('/status-preview/{id}', methods: ['POST'])]
    public function statusPreview(Request $request, TranslatorInterface $translator): JsonResponse
    {
        $fail = fn (string $message, int $status): JsonResponse => new JsonResponse([
            'status' => 'ko',
            'message' => $translator->trans($message, [], 'LleCruditBundle'),
        ], $status);

        $resource = $this->getResource($request, false);
        // The role first (without resource for an unknown id): the answer does not tell which ids exist
        if (!$this->isGranted('ROLE_' . $this->config->getName() . '_EDIT', $resource)) {
            return $fail('crudit.workflow.forbidden', Response::HTTP_FORBIDDEN);
        }
        if ($resource === null) {
            return $fail('crudit.flash.error.resource_not_found', Response::HTTP_NOT_FOUND);
        }
        $decision = $this->getShowMode()->resolve($this->config, $resource, true);
        if (!$decision->editable) {
            // Why, as the record read says it at its top
            return new JsonResponse([
                'status' => 'ok',
                'locked' => true,
                'message' => $decision->reason !== null
                    ? $translator->trans($decision->reason, [], $decision->reasonDomain ?? $this->config->getTranslationDomain())
                    : $translator->trans('crudit.show.read_only.unavailable', [], 'LleCruditBundle'),
            ]);
        }

        // The form fills the element (and the elements it changes) with the values typed, never validated: undone
        // after it (PreviewChanges), a flush later in the request (a listener, a handler of the project) must not save them
        $build = function () use ($request): mixed {
            foreach ($this->config->getBrickConfigs()[CrudConfigInterface::SHOW_FORM] ?? [] as $position => $brickConfig) {
                if ($brickConfig instanceof FormConfig && $brickConfig->isRecord()) {
                    // As BrickBuilder::build() prepares it for the record: the same id
                    $this->getBrickBuilder()->prepare($this->config, CrudConfigInterface::SHOW_FORM, $position, $brickConfig);
                    $request->attributes->set(RecordStatus::PREVIEW, true);

                    return $this->getBrickBuilder()->buildBrick($this->config, CrudConfigInterface::SHOW_FORM, $brickConfig)
                        ->getData()['status_preview'] ?? null;
                }
            }

            return null;
        };
        $preview = $this->container->has(PreviewChanges::class)
            ? $this->container->get(PreviewChanges::class)->run($resource, $build)
            : $build();
        if (!\is_array($preview)) {
            // No form of the record, or no status in it
            return $fail('crudit.workflow.no_status', Response::HTTP_NOT_FOUND);
        }
        if ($preview['expired'] ?? false) {
            // The token of the form is not valid
            return $fail('crudit.workflow.expired', Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(['status' => 'ok', 'locked' => false] + $preview);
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

    protected function redirectToReferrer(Request $request, string $default = "/"): RedirectResponse
    {
        $url = NavigationStack::peekFrom($request) ?? $default;

        return $this->redirect($url);
    }
}
