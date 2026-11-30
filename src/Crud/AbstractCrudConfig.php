<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Crud;

use Lle\CruditBundle\Brick\FilterBrick\FilterConfig;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\ShowBrick\ShowConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Action\DeleteAction;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Icon;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Exporter\Exporter;
use Lle\CruditBundle\Exporter\ExportParams;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\Attribute\Required;

abstract class AbstractCrudConfig implements CrudConfigInterface
{
    public const SORT_FIELD_PATTERN = '/^[a-z_]\w*(\.[a-z_]\w*)*$/i';
    public const SORT_ORDERS = ['ASC', 'DESC'];

    protected DatasourceInterface $datasource;

    protected ParameterBagInterface $parameterBag;

    abstract public function getFields(string $key): array;

    public function autoFields(array $fieldnames): array
    {
        $fields = [];
        foreach ($fieldnames as $field) {
            $fields[] = Field::new($field);
        }

        return $fields;
    }

    public function getFilterset(): ?FilterSetInterface
    {
        return $this->getDatasource()->getFilterset();
    }

    /**
     * @param string $pageKey
     * @return string|null
     */
    protected function getFormType(string $pageKey): ?string
    {
        $formFqcn = str_replace(
            'App\Crudit\Config',
            'App\Form\Crudit',
            str_replace('CrudConfig', 'Type', get_class($this))
        );

        // compatibility for old project
        if (!class_exists($formFqcn)) {
            $formFqcn = str_replace(
                'App\Crudit\Config',
                'App\Form',
                str_replace('CrudConfig', 'Type', get_class($this))
            );
        }

        return $formFqcn;
    }

    public function getListActions(): array
    {
        $actions = [];

        $actions[CrudConfigInterface::ACTION_LIST] = ListAction::new(
            CrudConfigInterface::LABEL_ACTION_LIST,
            $this->getPath(),
            Icon::new('arrow-circle-left')
        )
            ->setCssClass('btn btn-sm btn-secondary mt-2 ms-1 mt-md-0 crudit-action')
            ->setTemplate('@LleCrudit/brick/links/actions/_list.html.twig');

        $actions[CrudConfigInterface::ACTION_ADD] = ListAction::new(
            'action.add',
            $this->getPath(CrudConfigInterface::NEW),
            Icon::new('plus')
        )
            ->setCssClass('btn btn-sm btn-primary mt-2 ms-1 mt-md-0 crudit-action')
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::NEW));

        $actions[CrudConfigInterface::ACTION_EXPORT] = ListAction::new(
            'action.export',
            $this->getPath(CrudConfigInterface::EXPORT),
            Icon::new('file-export')
        )
            ->setCssClass('btn btn-sm btn-primary mt-2 ms-1 mt-md-0 crudit-export-action')
            ->setModal('@LleCrudit/modal/_export.html.twig')
            ->setConfig(
                [
                    'export' => [Exporter::EXCEL, Exporter::CSV, Exporter::PDF],
                ]
            )
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::EXPORT));

        return $actions;
    }

    public function getItemActions(): array
    {
        $actions = [];

        $actions[CrudConfigInterface::ACTION_SHOW] = ItemAction::new(
            'action.show',
            $this->getPath(CrudConfigInterface::SHOW),
            Icon::new('search')
        )
            ->setCssClass('btn btn-primary btn-sm crudit-action')
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::SHOW));

        $actions[CrudConfigInterface::ACTION_EDIT] = EditAction::new(
            'action.edit',
            $this->getPath(CrudConfigInterface::EDIT),
            Icon::new('edit')
        )
            ->setCssClass('btn btn-secondary btn-sm crudit-action')
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::EDIT));

        $actions[CrudConfigInterface::ACTION_DELETE] = DeleteAction::new(
            'action.delete',
            $this->getPath(CrudConfigInterface::DELETE),
            Icon::new('trash-alt')
        )
            ->setCssClass('btn btn-danger btn-sm crudit-action')
            ->setConfirmModal(true)
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::DELETE));

        return $actions;
    }

    public function getShowActions(): array
    {
        $actions = [];

        $actions[CrudConfigInterface::ACTION_LIST] = ItemAction::new(
            CrudConfigInterface::LABEL_ACTION_LIST,
            $this->getPath(),
            Icon::new('arrow-circle-left')
        )
            ->setCssClass('btn btn-secondary btn-sm ms-1 crudit-action')
            ->setTemplate('@LleCrudit/brick/links/actions/_list.html.twig')
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::INDEX));

        $actions[CrudConfigInterface::ACTION_EDIT] = EditAction::new(
            'action.edit',
            $this->getPath(CrudConfigInterface::EDIT),
            Icon::new('edit')
        )
            ->setCssClass('btn btn-secondary btn-sm ms-1 crudit-action')
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::EDIT));

        $actions[CrudConfigInterface::ACTION_DELETE] = DeleteAction::new(
            'action.delete',
            $this->getPath(CrudConfigInterface::DELETE),
            Icon::new('trash-alt')
        )
            ->setCssClass('btn btn-danger btn-sm ms-1 crudit-action')
            ->setConfirmModal(true)
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::DELETE));

        return $actions;
    }

    public function getDatasource(): DatasourceInterface
    {
        return $this->datasource;
    }

    /**
     * @param string[]|null $sortableProperties the properties the request may sort on,
     *                                          by default the sortable fields of the INDEX
     */
    public function getDatasourceParams(
        Request $request,
        ?string $sessionKey = null,
        ?array $sortableProperties = null,
    ): DatasourceParams {
        // this session will be reset when the filters are reset (see Lle\CruditBundle\Filter\FilterState)
        $sessionKey = $sessionKey ?? $this->getDatasourceParamsKey();
        $params = $request->getSession()->get($sessionKey, [
            'limit' => $this->getNbItems(),
            'offset' => 0,
            'sorts' => $this->getDefaultSort(),
        ]);

        /** @var string $name */
        $name = $this->getName();
        $limit = $request->query->get(strtolower($name) . '_limit');
        if ($limit !== null) {
            $params['limit'] = max((int)$limit, 1);
        }

        $offset = $request->query->get(strtolower($name) . '_offset');
        if ($offset !== null) {
            $params['offset'] = max((int)$offset, 0);
        }

        $sortField = $request->query->get(strtolower($name) . '_sort');
        $sortOrder = $request->query->get(strtolower($name) . '_sort_order');
        // Le tri est concaténé dans le ORDER BY DQL : seul un chemin de propriété et un sens ASC/DESC passent.
        // Le chemin doit en plus être une colonne triable de la liste, sinon on pourrait trier sur
        // une propriété jamais affichée (même d'une entité jointe) et la déduire de l'ordre des lignes.
        $sortableProperties ??= self::getSortableProperties(
            $this->getFields(CrudConfigInterface::INDEX),
            $this->getSortableField(),
        );
        if (
            $sortField !== null
            && preg_match(self::SORT_FIELD_PATTERN, $sortField) === 1
            && in_array($sortField, $sortableProperties, true)
        ) {
            $params['sorts'] = [[$sortField, $this->normalizeSortOrder($sortOrder)]];
        }

        $request->getSession()->set($sessionKey, $params);

        return new DatasourceParams(...array_values($params));
    }

    protected function normalizeSortOrder(?string $sortOrder): ?string
    {
        $sortOrder = strtoupper((string)$sortOrder);

        return in_array($sortOrder, self::SORT_ORDERS, true) ? $sortOrder : null;
    }

    /**
     * Properties of the sort links of a list: the name of a sortable field and its sortProperty option
     * (the sublists link the name, the lists the sortProperty), plus the field of the drag and drop sort.
     *
     * @param array $fields the fields of a list, other values (groups of fields) are ignored
     * @return string[]
     */
    public static function getSortableProperties(array $fields, ?string $sortableField = null): array
    {
        $properties = [];
        foreach ($fields as $field) {
            if (!$field instanceof Field || !$field->isSortable()) {
                continue;
            }

            $properties[] = $field->getName();
            $sortProperty = $field->getOptions()['sortProperty'] ?? null;
            if (is_string($sortProperty) && $sortProperty !== '') {
                $properties[] = $sortProperty;
            }
        }

        if ($sortableField !== null) {
            $properties[] = $sortableField;
        }

        return array_values(array_unique($properties));
    }

    public function getDatasourceParamsKey(): string
    {
        return strtolower('crudit_datasourceparams_' . $this->getName());
    }

    public function getController(): ?string
    {
        return null;
    }

    public function getName(): ?string
    {
        $className = get_class($this);

        return strtoupper(str_replace('CrudConfig', '', (substr($className, strrpos($className, '\\') + 1))));
    }

    public function getTitle(string $key): ?string
    {
        /** @var string $name */
        $name = $this->getName();

        return 'crud.title.' . strtolower($key) . '.' . strtolower($name);
    }

    public function getPath(string $context = self::INDEX, array $params = []): Path
    {
        return Path::new($this->getRootRoute() . '_' . $context, $params);
    }

    public function getBrickConfigs(): array
    {
        $indexBricks = [];
        $indexBricks[] = LinksConfig::new(['title' => $this->getTitle('list')])->setActions($this->getListActions());

        if ($this->getFilterset()) {
            $indexBricks[] = FilterConfig::new()
                ->setFilterset($this->getFilterset());
        }

        $indexBricks[] = ListConfig::new()
            ->addFields($this->getFields(CrudConfigInterface::INDEX))
            ->setActions($this->getItemActions())
            ->setBatchActions($this->getListActions());

        $showBricks = [];
        $showBricks[] = LinksConfig::new(['title' => $this->getTitle('show')])->setActions($this->getShowActions());
        $showBricks[] = ShowConfig::new()->addFields($this->getFields(CrudConfigInterface::SHOW));
        $tabs = $this->getTabConfig();
        if ($tabs) {
            $showBricks[] = $tabs;
        }

        return [
            CrudConfigInterface::INDEX => $indexBricks,
            CrudConfigInterface::SHOW => $showBricks,
            CrudConfigInterface::EDIT => [
                LinksConfig::new(['title' => $this->getTitle('edit')]),
                FormConfig::new()
                    ->setForm($this->getFormType(CrudConfigInterface::EDIT)),
            ],
            CrudConfigInterface::NEW => [
                LinksConfig::new(['title' => $this->getTitle('new')]),
                FormConfig::new()
                    ->setForm($this->getFormType(CrudConfigInterface::NEW)),
            ],
        ];
    }

    public function getTabConfig(): ?TabConfig
    {
        $tabs = $this->getTabs();
        if ($tabs) {
            $tabConf = TabConfig::new();

            // additional tabs
            foreach ($tabs as $label => $bricks) {
                if (!is_array($bricks)) {
                    $bricks = [$bricks];
                }

                if ($this->mustGenerateDefaultRole()) {
                    foreach ($bricks as $brick) {
                        if (!$brick->getRole()) {
                            $brick->setRole($this->getRoleBrick($brick, $label));
                        }
                    }

                    $tabConf->adds($label, $bricks, $this->getRoleTab($label));
                } else {
                    $tabConf->adds($label, $bricks);
                }
            }

            return $tabConf;
        }

        return null;
    }

    public function getRoleTab(string $label): string
    {
         return sprintf(
             'ROLE_%s_%s_%s',
             $this->getName(),
             'TAB',
             strtoupper(str_replace('tab.', '', $label))
         );
    }

    public function getRoleBrick(BrickConfigInterface $brick, string $label): string
    {
        $brickClass = get_class($brick);
        $brickClassPart = explode('\\', $brickClass);

        return sprintf(
            'ROLE_%s_%s_%s',
            $this->getName(),
            strtoupper(str_replace('Config', '', end($brickClassPart))),
            strtoupper(str_replace('tab.', '', $label))
        );
    }

    public function getTabs(): array
    {
        if (is_subclass_of($this->datasource->getClassName(), 'Gedmo\Loggable\Loggable')) {
            return ['tab.history' => HistoryConfig::new()];
        }

        return [];
    }

    public function getForm(mixed $resource): ?FormInterface
    {
        return null;
    }

    public function getDefaultSort(): array
    {
        $fields = $this->getFields(self::INDEX);

        return count($fields) > 0 ? [
            [
                $fields[0]->getName(),
                'ASC',
            ],
        ] : [];
    }

    public function getDefaultAutocompleteSort(): ?array
    {
        return null;
    }

    public function getExportParams(string $format): ExportParams
    {
        return ExportParams::new()
            ->setFilename($this->getName());
    }

    public function getAfterEditPath(): ?Path
    {
        return null;
    }

    public function getNbItems(): int
    {
        return 30;
    }

    public function getChoicesNbItems(): array
    {
        return [10, 30, 50, 100];
    }

    public function getTranslationDomain(): string
    {
        return 'messages';
    }

    public function fieldsToUpdate(int|string $id): array
    {
        return [];
    }

    public function eipToUpdate(int|string $id): array
    {
        return [];
    }

    /**
     * By default: the fields set editable in place in getFields() (for BASIC_FIELDS_KEYS and ADDITIONAL_FIELDS_KEYS)
     * and in the list, show and sublist bricks of this crud that display its own resources (tabs included).
     * Override it to allow fields rendered elsewhere: sublist of another crud, custom template, custom JS...
     *
     * @return Field[]
     */
    public function getEipFields(): array
    {
        $fields = [];
        foreach (array_merge(static::BASIC_FIELDS_KEYS, static::ADDITIONAL_FIELDS_KEYS) as $key) {
            $fields[] = $this->getFields($key);
        }

        $className = $this->getDatasource()->getClassName();
        foreach ($this->getBrickConfigs() as $brickConfigs) {
            foreach ($brickConfigs as $brickConfig) {
                foreach (array_merge([$brickConfig], $brickConfig->getChildren()) as $brick) {
                    if (
                        ($brick instanceof ListConfig || $brick instanceof ShowConfig || $brick instanceof SublistConfig)
                        && $brick->setCrudConfig($this)->getDatasource()->getClassName() === $className
                    ) {
                        $fields[] = $brick->getFields();
                    }
                }
            }
        }

        $eipFields = [];
        array_walk_recursive($fields, function (mixed $field) use (&$eipFields): void {
            if ($field instanceof Field && $field->getEditInPlace()) {
                $eipFields[] = $field;
            }
        });

        return $eipFields;
    }

    public function getTotalFields(): array
    {
        return [];
    }

    public function getSublistTotalFields(): array
    {
        return [];
    }

    public function getSortableField(): ?string
    {
        return null;
    }

    public function getSortableUrl(): ?Path
    {
        return null;
    }

    public function getListAutoRefresh(): ?int
    {
        return null;
    }

    public function getShowAutoRefresh(): ?int
    {
        return null;
    }

    public function getShowNumberFieldGroupsOpened(): ?int
    {
        return null;
    }

    #[Required]
    public function setParameterBag(ParameterBagInterface $parameterBag): void
    {
        $this->parameterBag = $parameterBag;
    }

    public function mustGenerateDefaultRole(): bool
    {
        return (bool)$this->parameterBag->get('lle_crudit.generate_default_role');
    }

    public function getCssClassColumnsForm(): string
    {
        /** @var string $cssClassColumnsForm */
        $cssClassColumnsForm = $this->parameterBag->get('lle_crudit.css_class_columns_form');

        return $cssClassColumnsForm;
    }

    public function getNumberCardsPerRow(): int
    {
        return (int)$this->parameterBag->get('lle_crudit.number_cards_per_row');
    }

    public function getCssClassColumnsCard(): string
    {
        /** @var string $cssClassColumnsByCard */
        $cssClassColumnsByCard = $this->parameterBag->get('lle_crudit.css_class_columns_card');

        return $cssClassColumnsByCard;
    }

    public function getCssClassColumnsShow(): string
    {
        /** @var string $cssClassColumnsShow */
        $cssClassColumnsShow = $this->parameterBag->get('lle_crudit.css_class_columns_show');

        return $cssClassColumnsShow;
    }
}
