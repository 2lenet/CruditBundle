<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\SublistBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Brick\RuptureAwareTrait;
use Lle\CruditBundle\Builder\ListLinkQuery;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\FilterTypeInterface;
use Lle\CruditBundle\Datasource\DatasourceFilter;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SublistFactory extends AbstractBasicBrickFactory
{
    use RuptureAwareTrait;

    protected FieldRegistry $fieldRegistry;
    protected TranslatorInterface $translator;

    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        FieldRegistry $fieldRegistry,
        TranslatorInterface $translator,
        private UrlGeneratorInterface $urlGenerator,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
        parent::__construct($resourceResolver, $requestStack);
        $this->fieldRegistry = $fieldRegistry;
        $this->translator = $translator;
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (SublistConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $view = new BrickView($brickConfigurator);
        if ($brickConfigurator instanceof SublistConfig) {
            $config = $brickConfigurator->getConfig($this->getRequest());
            // refused: not shown (its template checks the role too), no query
            $role = $brickConfigurator->getRole();
            if (null !== $role && !$this->authorizationChecker->isGranted($role)) {
                return $view
                    ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/sublist_items')
                    ->setConfig($config)
                    ->setData(['add_form' => null]);
            }
            $resource = $this->getResource($brickConfigurator);
            // the lines first: they add the filter on the record that the totals need
            $lines = $this->getLines($brickConfigurator);
            $totals = $this->getTotals($brickConfigurator);
            $groupedTotals = $this->getGroupedTotals($brickConfigurator);

            $view
                ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/sublist_items')
                ->setConfig($config)
                ->setPath($this->getPath($brickConfigurator))
                ->setData([
                    'resource' => $resource,
                    'lines' => $lines,
                    'totals' => $totals,
                    'grouped_totals' => $groupedTotals,
                    'batch_actions' => [],
                    // set by TabFactory: the view of the form of the tab that adds an element (FormConfig::setSublist())
                    'add_form' => null,
                    // an element was just added by that form: shown open again for the next one
                    'added' => $this->isAdded($brickConfigurator),
                    'add_url' => $this->getAddUrl($brickConfigurator, $resource),
                    'list_url' => $this->getListUrl($brickConfigurator),
                ]);
        }

        return $view;
    }

    public function getPath(BrickConfigInterface $brickConfig): Path
    {
        return $brickConfig->getCrudConfig()->getPath(
            'brick',
            array_merge($this->getRequestParameters(), ['idBrick' => $brickConfig->getId(), '_format' => 'html'])
        );
    }

    /** @return ResourceView[] */
    private function getLines(SublistConfig $brickConfigurator): array
    {
        $lines = [];
        $foreignKeyValue = $this->getRequest()->attributes->get('id');
        // normal list
        /** @var DatasourceParams $dsParams */
        $dsParams = $brickConfigurator->getDatasourceParams();
        $fkFilter = new DatasourceFilter($brickConfigurator->getFieldname(), $foreignKeyValue);
        $fkFilter->setOperator("IN");
        $dsParams->setEnableFilters(false);
        $dsParams->setFilters(array_merge($dsParams->getFilters(), [$fkFilter]));
        $dsParams->setCount($brickConfigurator->getDatasource()->count($dsParams));
        $this->prependRuptureSorts($dsParams, $this->resourceResolver->filterFields($brickConfigurator->getFields()));
        $resources = $brickConfigurator->getDatasource()->list($dsParams);

        foreach ($resources as $resource) {
            $lines[] = $this->resourceResolver->resolve(
                $resource,
                $this->getFields($brickConfigurator),
                $brickConfigurator->getDatasource(),
                $brickConfigurator->getSubCrudConfig()
            );
        }

        return $this->annotateRuptureBreaks($lines);
    }

    private function getResource(SublistConfig $brickConfigurator): object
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

        return $resource;
    }

    private function getTotals(SublistConfig $brickConfigurator): array
    {
        /** @var CrudConfigInterface $crudConfig */
        $crudConfig = $brickConfigurator->getSubCrudConfig();

        $totalFields = $this->resourceResolver->filterTotalFields($crudConfig->getSublistTotalFields());

        if (count($totalFields) > 0) {
            /** @var DatasourceParams $dsParams */
            $dsParams = $brickConfigurator->getDatasourceParams();
            $dsParams->setCount($brickConfigurator->getDatasource()->count($dsParams));
            /** @var array $totalByField */
            $totalByField = $brickConfigurator->getDatasource()->getTotals($dsParams, $totalFields);

            return $this->buildTotalFieldViews($totalFields, $totalByField);
        }

        return [];
    }

    private function getGroupedTotals(SublistConfig $brickConfigurator): array
    {
        /** @var CrudConfigInterface $crudConfig */
        $crudConfig = $brickConfigurator->getSubCrudConfig();

        return $this->computeGroupedTotals(
            $brickConfigurator->getDatasource(),
            $brickConfigurator->getDatasourceParams(),
            $this->resourceResolver->filterTotalFields($crudConfig->getSublistTotalFields()),
            $this->resourceResolver->filterFields($brickConfigurator->getFields())
        );
    }

    /**
     * The fields know the CRUD that declares them: the server finds them again when one is edited in place.
     *
     * @return Field[]
     */
    private function getFields(SublistConfig $brickConfigurator): array
    {
        $fields = $brickConfigurator->getFields();
        $owner = get_class($brickConfigurator->getCrudConfig());
        foreach ($fields as $field) {
            $field->setSublistOwner($owner);
        }

        return $fields;
    }

    /**
     * An element was just added under this sublist (?crudit_add=<fieldname>): the same property, in the same tab (two
     * tabs may each have a sublist with a form on the same property).
     */
    private function isAdded(SublistConfig $brickConfigurator): bool
    {
        $query = $this->getRequest()->query;

        return $brickConfigurator->getFieldname() === $query->get(ListLinkQuery::ADDED_PARAM)
            && $brickConfigurator->getTab() === $query->get('tab');
    }

    /** The page that creates an element (SublistConfig::setAddPath()), if the user may open it. */
    private function getAddUrl(SublistConfig $brickConfigurator, object $resource): ?string
    {
        $path = $brickConfigurator->getAddPath($resource);
        if (null === $path) {
            return null;
        }
        if (null !== $path->getRole() && !$this->authorizationChecker->isGranted($path->getRole())) {
            return null;
        }

        return $this->urlGenerator->generate($path->getRoute(), $path->getParams());
    }

    /**
     * The list of the sub-CRUD filtered on the record (SublistConfig::setListLink()), as its filters send it
     * (FilterState), on page 1; null without the right to see the list.
     *
     * @throws CruditException if the filter is not an EntityFilterType of the filterset of the sub-CRUD (the link would
     *                         show every element)
     */
    private function getListUrl(SublistConfig $brickConfigurator): ?string
    {
        $filter = $brickConfigurator->getListLinkFilter();
        $id = $this->getRequest()->attributes->get('id');
        if (null === $filter || !$id) {
            return null;
        }
        $crud = $brickConfigurator->getSubCrudConfig();
        $filterset = $crud->getFilterset();
        $filterType = null;
        foreach ($filterset?->getFilters() ?? [] as $candidate) {
            if ($candidate->getId() === $filter) {
                $filterType = $candidate;
                break;
            }
        }
        if (null === $filterset || !$filterType instanceof EntityFilterType) {
            throw new CruditException(sprintf(
                'The link to the list of the sublist "%s" needs the filter "%s" in the filterset of %s, an %s (%s): add it, or give the id of another one to setListLink().',
                $brickConfigurator->getFieldname(),
                $filter,
                $crud::class,
                EntityFilterType::class,
                null === $filterType ? 'not found' : $filterType::class . ' given',
            ));
        }
        $role = sprintf('ROLE_%s_%s', $crud->getName(), CrudConfigInterface::INDEX);
        if (!$this->authorizationChecker->isGranted($role)) {
            return null;
        }
        $key = 'filter_' . $filterset->getId() . '_' . $filter;

        return $this->urlGenerator->generate($crud->getRootRoute() . '_index', [
            $key . '_op' => FilterTypeInterface::OPERATOR_IN,
            $key . '_value' => (string) $id,
            strtolower((string) $crud->getName()) . '_offset' => 0,
        ]);
    }

    public function getRequestParametersScop(): array
    {
        return ['id'];
    }
}
