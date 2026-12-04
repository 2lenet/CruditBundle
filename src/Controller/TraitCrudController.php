<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Controller;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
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
use Symfony\Component\Workflow\Registry;
use Symfony\Contracts\Translation\TranslatorInterface;

trait TraitCrudController
{
    public const int AUTOCOMPLETE_DEFAULT_LIMIT = 20;
    public const int AUTOCOMPLETE_MAX_LIMIT = 100;
    public const int AUTOCOMPLETE_MAX_LENGTH = 255;
    public const int AUTOCOMPLETE_MAX_WORDS = 10;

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
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT', $resource);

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

    #[Route('/delete/{id}')]
    public function delete(Request $request): Response
    {
        $resource = $this->getResource($request, false);
        if (!$resource) {
            $this->addFlash('danger', 'crudit.flash.error.resource_not_found');

            return $this->redirectToRoute($this->config->getRootRoute() . "_index");
        }
        if (method_exists($resource, 'canDelete')) {
            $check = $resource->canDelete();

            if ($check === false || is_string($check)) {
                $this->addFlash('danger', 'crudit.flash.error.delete');

                return $this->redirectToRoute($this->config->getRootRoute() . "_index");
            }
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_DELETE', $resource);

        $dataSource = $this->config->getDatasource();
        $dataSource->delete($dataSource->getIdentifier($resource));

        $stack = $request->hasSession()
            ? (json_decode($request->getSession()->get(NavigationStack::SESSION_KEY, '[]'), true) ?? [])
            : [];
        $backUrl = !empty($stack) ? end($stack) : null;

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
        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT');

        $sortField = $this->config->getSortableField();
        if ($sortField === null) {
            return new JsonResponse(['status' => 'ko'], Response::HTTP_FORBIDDEN);
        }

        $ids = json_decode($request->getContent(), true);
        if (!is_array($ids)) {
            return new JsonResponse(['sattus' => 'ko'], Response::HTTP_BAD_REQUEST);
        }

        $this->config->getDatasource()->applySort($ids, $sortField);

        return new JsonResponse(['status' => 'ok']);
    }

    #[Route('/autocomplete')]
    public function autocomplete(Request $request): Response
    {
        $this->denyAccessUnlessAutocompleteGranted($request);

        $dataSource = $this->config->getDatasource();
        $res = [];
        $offset = max(0, $request->query->getInt('offset'));
        $limit = $request->query->getInt('limit');
        $limit = $limit > 0 ? min($limit, self::AUTOCOMPLETE_MAX_LIMIT) : self::AUTOCOMPLETE_DEFAULT_LIMIT;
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

    #[Route('/editdata/{id}')]
    public function editdata(string $id, Request $request, TranslatorInterface $translator, ValidatorInterface $validator): Response
    {
        try {
            $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_EDIT');

            $dataSource = $this->config->getDatasource();

            $data = json_decode($request->request->get("data", "{}"), true);

            $item = $this->getResource($request);

            if (!$item || !is_array($data)) {
                return new JsonResponse([
                    "status" => "ko",
                    "message" => $translator->trans("crudit.flash.error.eip.bad_request", [], "LleCruditBundle"),
                ], Response::HTTP_BAD_REQUEST);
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
        if (count($this->config->getTotalFields()) > 0) {
            $dsParams = $this->config->getDatasourceParams($request);
            $dsParams->setCount($this->config->getDatasource()->count($dsParams));
            /** @var array $totalByField */
            $totalByField = $this->config->getDatasource()->getTotals($dsParams, $this->config->getTotalFields());

            $i = 0;
            $fieldViews = [];
            foreach ($this->config->getTotalFields() as $field) {
                $i++;

                $fieldView = new FieldView($field['field'], $totalByField[$i]);
                $fieldView->setOptions($field['field']->getOptions());

                $totals[] = [
                    'field' => $fieldView,
                    'total' => $totalByField[$i]
                ];
            }
        }

        $format = $request->query->get("format", "csv");
        $params = $this->config->getExportParams($format);

        $path = $exporter->export(
            $generator(),
            $format,
            $params,
            $totals,
        );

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

    #[Route('/workflow/{id}')]
    public function workflowTransition(Request $request, Registry $wfRegistry, $id): Response
    {
        $transition = $request->query->get("transition");
        $workflowName = $request->query->get("name");
        $dataSource = $this->config->getDatasource();
        $item = $dataSource->get($id);

        if ($item && $transition) {
            $roleTransition = str_replace("-", "_", strtoupper($transition));
            $this->denyAccessUnlessGranted(
                "ROLE_" . strtoupper($workflowName) . "_WF_" . $roleTransition
            );

            foreach ($wfRegistry->all($item) as $wf) {
                if ($wf->can($item, $transition)) {
                    $wf->apply($item, $transition);
                    $dataSource->save($item);
                }
            }
        }

        return $this->redirectToReferrer($request);
    }

    /**
     * Three ways to be allowed, one per use of the autocomplete:
     * - form fields, filters...: the route was noted in session when its URL was generated by the router
     *   during a request of the user (see AutocompleteAccessRouter), and stays allowed for the whole session;
     * - multiple search: ROLE_<CRUD>_SHOW, since each result leads to the show page
     *   (the template only displays the entities the user has this role for);
     * - ROLE_<CRUD>_INDEX: the user can already see the list.
     * Roles are checked without resource.
     */
    protected function denyAccessUnlessAutocompleteGranted(Request $request): void
    {
        $route = (string)$request->attributes->get('_route');

        if (
            AutocompleteAccessRouter::isNoted($request, $route)
            || $this->isGranted('ROLE_' . $this->config->getName() . '_INDEX')
        ) {
            return;
        }

        $this->denyAccessUnlessGranted('ROLE_' . $this->config->getName() . '_SHOW');
    }

    /**
     * Search term limited to AUTOCOMPLETE_MAX_LENGTH characters and AUTOCOMPLETE_MAX_WORDS words.
     */
    private function getAutocompleteQueryTerm(Request $request): string
    {
        $query = mb_substr(trim((string)$request->query->get('q', '')), 0, self::AUTOCOMPLETE_MAX_LENGTH);
        $words = array_filter(explode(' ', $query), fn(string $word) => $word !== '');

        return implode(' ', array_slice($words, 0, self::AUTOCOMPLETE_MAX_WORDS));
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
        $stack = $request->hasSession()
            ? (json_decode($request->getSession()->get(NavigationStack::SESSION_KEY, '[]'), true) ?? [])
            : [];
        $url = !empty($stack) ? end($stack) : $default;

        return $this->redirect($url);
    }
}
