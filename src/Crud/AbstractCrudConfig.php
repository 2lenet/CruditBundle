<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Crud;

use Lle\CruditBundle\Brick\FilterBrick\FilterConfig;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\ShowBrick\ShowConfig;
use Lle\CruditBundle\Brick\TabBrick\Tab;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Datasource\SortProperty;
use Lle\CruditBundle\Dto\Action\DeleteAction;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Icon;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Dto\ShowAlert;
use Lle\CruditBundle\Exporter\Exporter;
use Lle\CruditBundle\Exporter\ExportParams;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\Attribute\Required;

abstract class AbstractCrudConfig implements CrudConfigInterface
{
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
            'action.back',
            $this->getPath(),
            Icon::new('back')
        )
            ->setBack();

        $actions[CrudConfigInterface::ACTION_ADD] = ListAction::new(
            'action.add',
            $this->getPath(CrudConfigInterface::NEW),
            Icon::new('add')
        )
            ->setPrimary()
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::NEW));

        $actions[CrudConfigInterface::ACTION_EXPORT] = ListAction::new(
            'action.export',
            $this->getPath(CrudConfigInterface::EXPORT),
            Icon::new('download')
        )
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
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::SHOW));

        // A record that is its own form (lot 3.3.g) is edited on the record: the edit page stays valid
        $actions[CrudConfigInterface::ACTION_EDIT] = EditAction::new(
            'action.edit',
            $this->getPath($this->getShowMode() === CrudConfigInterface::SHOW_MODE_FORM ? CrudConfigInterface::SHOW : CrudConfigInterface::EDIT),
            Icon::new('edit')
        )
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::EDIT));

        $actions[CrudConfigInterface::ACTION_DELETE] = DeleteAction::new(
            'action.delete',
            $this->getPath(CrudConfigInterface::DELETE),
            Icon::new('delete')
        )
            ->setVariant('danger')
            ->setConfirmModal(true)
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::DELETE));

        return $actions;
    }

    public function getShowActions(): array
    {
        $actions = [];

        $actions[CrudConfigInterface::ACTION_LIST] = ItemAction::new(
            'action.back',
            $this->getPath(),
            Icon::new('back')
        )
            ->setBack()
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::INDEX));

        $actions[CrudConfigInterface::ACTION_EDIT] = EditAction::new(
            'action.edit',
            $this->getPath(CrudConfigInterface::EDIT),
            Icon::new('edit')
        )
            ->setPrimary()
            ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::EDIT));

        $actions[CrudConfigInterface::ACTION_DELETE] = DeleteAction::new(
            'action.delete',
            $this->getPath(CrudConfigInterface::DELETE),
            Icon::new('delete')
        )
            ->setVariant('danger')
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

        // An offset that is not the first row of a page (a link of an older version, a changed limit: 30 rows at the
        // limit of 50) would show rows 31 to 80 as the page 1: back to the first row of its page
        if ($params['limit'] > 0) {
            $params['offset'] = intdiv($params['offset'], $params['limit']) * $params['limit'];
        }

        $sortField = $request->query->get(strtolower($name) . '_sort');
        $sortOrder = $request->query->get(strtolower($name) . '_sort_order');
        // The sort is concatenated into the DQL ORDER BY: only a property path and an ASC/DESC order pass.
        // The path must also be a sortable column of the list, otherwise a property never displayed
        // (even of a joined entity) could be sorted on and guessed from the order of the rows.
        if ($sortField !== null && preg_match(SortProperty::FIELD_PATTERN, $sortField) === 1) {
            $sortableProperties ??= SortProperty::sortablePropertiesOf(
                $this->getFields(CrudConfigInterface::INDEX),
                $this->getSortableField(),
            );
            if (in_array($sortField, $sortableProperties, true)) {
                $params['sorts'] = [[$sortField, SortProperty::normalizeOrder($sortOrder)]];
            }
        }

        $request->getSession()->set($sessionKey, $params);

        return (new DatasourceParams(...array_values($params)))
            ->setSortableField($this->getSortableField());
    }

    public function setDatasourceOffset(Request $request, int $offset, ?string $sessionKey = null): void
    {
        $session = $request->getSession();
        $sessionKey = $sessionKey ?? $this->getDatasourceParamsKey();
        $params = $session->get($sessionKey);
        if (is_array($params)) {
            $params['offset'] = max($offset, 0);
            $session->set($sessionKey, $params);
        }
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

        $bricks = [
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
        if ($this->getShowMode() === CrudConfigInterface::SHOW_MODE_FORM) {
            $bricks[CrudConfigInterface::SHOW_FORM] = $this->getShowFormBricks();
        }

        return $bricks;
    }

    /**
     * The record that is its own form (lot 3.3.g): its header without "Edit" (Save is the primary action, in the bar
     * of the form), its alert and key information (a ShowConfig without fields), the form to edit it (the one of the
     * edit page, its sections of getShowFormSections()), then its tabs.
     *
     * @return BrickConfigInterface[]
     */
    protected function getShowFormBricks(): array
    {
        $actions = $this->getShowActions();
        unset($actions[CrudConfigInterface::ACTION_EDIT]);

        $bricks = [
            LinksConfig::new(['title' => $this->getTitle('show')])->setActions($actions),
            ShowConfig::new(),
            FormConfig::new()
                ->setForm($this->getFormType(CrudConfigInterface::EDIT))
                ->setRecord(true),
        ];
        $tabs = $this->getTabConfig();
        if ($tabs) {
            $bricks[] = $tabs;
        }

        return $bricks;
    }

    public function getTabConfig(): ?TabConfig
    {
        $tabs = $this->getTabs();
        if ($tabs) {
            $tabConf = TabConfig::new();

            // additional tabs: a brick, a list of bricks, or a Tab (its id, its counter…). For a Tab, its label gives
            // its roles as its id: the key is only an index.
            foreach ($tabs as $key => $bricks) {
                $tab = $bricks instanceof Tab ? $bricks : Tab::new((string) $key, is_array($bricks) ? $bricks : [$bricks]);
                $label = $tab->getLabel();

                if ($this->mustGenerateDefaultRole()) {
                    foreach ($tab->getBricks() as $brick) {
                        if (!$brick->getRole()) {
                            $brick->setRole($this->getRoleBrick($brick, $label));
                        }
                    }
                    $tab->setRole($tab->getRole() ?? $this->getRoleTab($label));
                }

                $tabConf->addTab($tab);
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
     * and in the list and show bricks of this crud that display its own resources (tabs included).
     * Not those of a sublist: its cells sign their element and their field (EditInPlaceExtension::scope()), declared
     * here they would be editable in every element of the crud.
     * Override it to allow fields rendered elsewhere: custom template, custom JS...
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
                        ($brick instanceof ListConfig || $brick instanceof ShowConfig)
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

    /**
     * Most fields on a line of the forms of this CRUD (1 to 4), `lle_crudit.form_columns` by default (4).
     */
    public function getFormColumns(): int
    {
        return (int)$this->parameterBag->get('lle_crudit.form_columns');
    }

    public function getShowColumns(): int
    {
        return (int)$this->parameterBag->get('lle_crudit.show_columns');
    }

    public function getShowSectionColumns(): array
    {
        return [];
    }

    public function getShowWideSections(): array
    {
        return [];
    }

    public function getShowHighlights(): array
    {
        return [];
    }

    public function getShowSubtitle(object $resource): ?string
    {
        return null;
    }

    public function getShowAlert(object $resource): ?ShowAlert
    {
        return null;
    }

    public function isShowStatusInHeader(): bool
    {
        return true;
    }

    public function getShowMode(): string
    {
        return CrudConfigInterface::SHOW_MODE_READ;
    }

    public function getShowFormSections(): ?array
    {
        return null;
    }
}
