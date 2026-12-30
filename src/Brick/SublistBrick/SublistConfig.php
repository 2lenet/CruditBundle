<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\SublistBrick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Datasource\SortProperty;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Path;
use Symfony\Component\HttpFoundation\Request;

/**
 * A sublist of a record (lot 3.3.c): the elements of another CRUD linked to the record by `$fieldname` (the property of
 * the element that points to the record), in the Table of the list (sort, totals, ruptures, actions of the rows, cards on
 * a phone), with a pager without the choice of the rows per page.
 *
 * Above the table: its title (`<h3>`), a link to the list of the CRUD filtered on the record (setListLink()) and the
 * button to add an element:
 * - a form of the same tab, `FormConfig::setSublist(<fieldname>)`, is rendered under the sublist behind this button
 *   (TabConfig::addTab() links them); once an element is added, it is shown open again for the next one;
 * - else, setAddPath(): a link to the page that creates the element (an element that has its own full form).
 * In a tab without a counter of its own (Tab::setCount()), the counter is the number of elements of its first sublist.
 */
class SublistConfig extends AbstractBrickConfig
{
    /** @var Field[] */
    private array $fields = [];
    /** @var ItemAction[] */
    private array $actions = [];
    private ?DatasourceInterface $datasource = null;
    private ?DatasourceParams $datasourceParams = null;
    private string $className;
    private string $fieldname;
    private bool $sortable = false;
    protected CrudConfigInterface $subCrudConfig;
    private ?string $tab = null;
    private ?string $tabLabel = null;
    private ?FormConfig $addForm = null;
    /** @var Path|(callable(object): ?Path)|null */
    private mixed $addPath = null;
    private ?string $addLabel = null;
    private ?string $listLinkFilter = null;
    private ?string $listLinkLabel = null;
    private ?string $emptyText = null;

    public function __construct(string $fieldname, CrudConfigInterface $subCrudConfig, array $options = [])
    {
        $this->fieldname = $fieldname;
        $this->options = $options;
        $this->subCrudConfig = $subCrudConfig;
        $this->datasource = $subCrudConfig->getDatasource();
    }

    public static function new(string $fieldname, CrudConfigInterface $subCrudConfig, array $options = []): self
    {
        return new self($fieldname, $subCrudConfig, $options);
    }

    public function getDatasource(): DatasourceInterface
    {
        return $this->datasource ?? $this->getCrudConfig()->getDatasource();
    }

    public function setDatasource(DatasourceInterface $datasource): self
    {
        $this->datasource = $datasource;

        return $this;
    }

    public function addAction(ItemAction $action): self
    {
        $this->actions[] = $action;

        return $this;
    }

    public function getConfig(Request $request): array
    {
        $sessionKey = $this->crudConfig->getDatasourceParamsKey()
            . "_sublist_" . $this->subCrudConfig->getName() . $request->attributes->get("id");

        $subDatasourceParams = $this->subCrudConfig->getDatasourceParams(
            $request,
            $sessionKey,
            SortProperty::sortablePropertiesOf($this->getFields(), $this->subCrudConfig->getSortableField()),
        );

        if ($this->getDatasourceParams()) {
            $subDatasourceParams->setNonDefaultValuesOnSubDatasourceParams($this->getDatasourceParams());
        }

        $this->setDatasourceParams($subDatasourceParams);

        $sortable = $this->isSortableActive();

        return [
            'fields' => $this->getFields(),
            'actions' => $this->getActions(),
            'batch_actions' => [],
            'name' => $this->subCrudConfig->getName(),
            'title' => $this->getTitle(),
            'titleCss' => $this->getTitleCss(),
            'datasource_params' => $this->getDatasourceParams(),
            'detail' => null,
            'hidden_action' => false,
            'bulk' => false,
            'sort' => ['name' => 'id', 'direction' => 'ASC'],
            'sortable' => $sortable,
            'sort_url' => $sortable
                ? ($this->subCrudConfig->getSortableUrl() ?? $this->subCrudConfig->getPath(CrudConfigInterface::SORT))
                : null,
            'canModifyNbEntityPerPage' => false,
            'choices_nb_items' => $this->subCrudConfig->getChoicesNbItems(),
            'translation_domain' => $this->getCrudConfig()->getTranslationDomain(),
            // the ids of the rows and cells: sublist-<name>-<id>[-<field>-<label>], as in 1.x (fieldsToUpdate)
            'dom_prefix' => 'sublist',
            // kept in the links of the sort and of the pager
            'tab' => $this->tab,
            // the title of the sublist (its <h3>, the name of its table): its own, else the label of its tab
            'heading' => $this->getTitle() ?? $this->tabLabel,
            'add_label' => $this->addLabel,
            'list_link_label' => $this->listLinkLabel,
            'empty_text' => $this->emptyText,
        ];
    }

    /** @return Field[] */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function setFields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    public function getActions(): array
    {
        return $this->actions;
    }

    public function setActions(array $actions): self
    {
        $this->actions = $actions;

        return $this;
    }

    public function getDatasourceParams(): ?DatasourceParams
    {
        return $this->datasourceParams;
    }

    public function setDatasourceParams(DatasourceParams $datasourceParams): self
    {
        $this->datasourceParams = $datasourceParams;

        return $this;
    }

    public function add(string $name, ?string $type = null, array $options = []): self
    {
        return $this->addField(Field::new($name, $type, $options));
    }

    public function addField(Field $field): self
    {
        $this->fields[] = $field;

        return $this;
    }

    public function getClassName(): ?string
    {
        return $this->className;
    }

    public function setClassName(string $className): self
    {
        $this->className = $className;

        return $this;
    }

    /**
     * @return mixed
     */
    public function getFieldname()
    {
        return $this->fieldname;
    }

    /**
     * @param mixed $fieldname
     * @return SublistConfig
     */
    public function setFieldname($fieldname)
    {
        $this->fieldname = $fieldname;

        return $this;
    }

    public function withSortable(): self
    {
        $this->sortable = true;

        return $this;
    }

    private function isSortableActive(): bool
    {
        if (!$this->sortable || $this->subCrudConfig->getSortableField() === null) {
            return false;
        }

        $sorts = $this->getDatasourceParams()?->getSorts();
        $primarySort = $sorts[0] ?? null;
        $primarySortField = is_array($primarySort) ? $primarySort[0] : $primarySort;
        $primarySortDir = is_array($primarySort) ? strtoupper($primarySort[1] ?? 'ASC') : 'ASC';

        return $primarySortField === $this->subCrudConfig->getSortableField() && $primarySortDir === 'ASC';
    }

    public function getSubCrudConfig(): CrudConfigInterface
    {
        return $this->subCrudConfig;
    }

    /** The tab of the record that holds the sublist (TabConfig::addTab()): kept in the links of its sort and its pager. */
    public function setTab(?string $tab, ?string $tabLabel = null): self
    {
        $this->tab = $tab;
        $this->tabLabel = $tabLabel;

        return $this;
    }

    public function getTab(): ?string
    {
        return $this->tab;
    }

    /** The label of the tab that holds the sublist: its title, when it has none of its own. */
    public function getTabLabel(): ?string
    {
        return $this->tabLabel;
    }

    /**
     * The form to add an element, rendered under the sublist behind the button "Add" (set by TabConfig::addTab() for
     * the FormConfig::setSublist(<fieldname>) of the same tab).
     *
     * @internal
     */
    public function setAddForm(?FormConfig $addForm): self
    {
        $this->addForm = $addForm;

        return $this;
    }

    public function getAddForm(): ?FormConfig
    {
        return $this->addForm;
    }

    /**
     * The page that creates an element, for an element that has its own full form ("New intervention" on a client):
     * a link instead of a form under the sublist. A Path, or `fn (object $record): ?Path` for a path that depends on the
     * record (null: no link). Shown only with the role of the path. A form of the tab (FormConfig::setSublist()) wins.
     *
     * @param Path|(callable(object): ?Path)|null $path
     * @param string|null $label translated in the domain of the CRUD, `crudit.sublist.add` by default
     */
    public function setAddPath(Path|callable|null $path, ?string $label = null): self
    {
        $this->addPath = $path;
        $this->addLabel = $label;

        return $this;
    }

    /** The path of setAddPath() for the record. */
    public function getAddPath(?object $record): ?Path
    {
        if ($this->addPath instanceof Path || null === $this->addPath) {
            return $this->addPath;
        }

        return null === $record ? null : ($this->addPath)($record);
    }

    /** The label of the button "Add" (form or path), translated in the domain of the CRUD; `crudit.sublist.add` by default. */
    public function setAddLabel(?string $label): self
    {
        $this->addLabel = $label;

        return $this;
    }

    /**
     * A link "Open in the list": the list of the sub-CRUD filtered on the record, by its filter `$filter` (an
     * EntityFilterType of its filterset, else a CruditException when the record is shown; the fieldname of the sublist
     * by default), on page 1.
     *
     * @param string|null $label translated in the domain of the CRUD, `crudit.sublist.list_link` by default
     */
    public function setListLink(?string $filter = null, ?string $label = null): self
    {
        $this->listLinkFilter = $filter ?? $this->fieldname;
        $this->listLinkLabel = $label;

        return $this;
    }

    /** The filter of the link to the list, null without link. */
    public function getListLinkFilter(): ?string
    {
        return $this->listLinkFilter;
    }

    /** The text shown when the sublist is empty, translated in the domain of the CRUD; `crudit.sublist.empty` by default. */
    public function setEmptyText(?string $emptyText): self
    {
        $this->emptyText = $emptyText;

        return $this;
    }
}
