<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\ListBrick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Field\Field;
use Symfony\Component\HttpFoundation\Request;

class ListConfig extends AbstractBrickConfig
{
    /** @var Field[] */
    private array $fields = [];
    /** @var ItemAction[] */
    private array $actions = [];
    /** @var ListAction[] */
    private array $batch_actions = [];
    private ?DatasourceInterface $datasource = null;
    private DatasourceParams $datasourceParams;
    private string $className;

    public function __construct(array $options = [])
    {
        $this->options = $options;
    }

    public static function new(array $options = []): self
    {
        return new self($options);
    }

    public function setCrudConfig(CrudConfigInterface $crudConfig): self
    {
        parent::setCrudConfig($crudConfig);
        if ($this->datasource === null) {
            $this->setDatasource($crudConfig->getDatasource());
        }

        return $this;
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

    public function getBatchActions(): array
    {
        return $this->batch_actions;
    }

    public function getConfig(Request $request): array
    {
        $this->setDatasourceParams($this->getCrudConfig()->getDatasourceParams(
            $request,
            null,
            AbstractCrudConfig::getSortableProperties($this->getFields(), $this->getCrudConfig()->getSortableField()),
        ));

        $sortable = $this->isSortableActive();

        return [
            'fields' => $this->getFields(),
            'actions' => $this->getActions(),
            'batch_actions' => $this->getBatchActions(),
            'name' => $this->getCrudConfig()->getName(),
            'title' => $this->getCrudConfig()->getTitle('list'),
            'datasource_params' => $this->getDatasourceParams(),
            'detail' => null,
            'hidden_action' => false,
            'bulk' => false,
            'sort' => ['name' => 'id', 'direction' => 'ASC'],
            'sortable' => $sortable,
            'sort_url' => $sortable
                ? ($this->getCrudConfig()->getSortableUrl() ?? $this->getCrudConfig()->getPath(CrudConfigInterface::SORT))
                : null,
            'choices_nb_items' => $this->getCrudConfig()->getChoicesNbItems(),
            'translation_domain' => $this->getCrudConfig()->getTranslationDomain(),
        ];
    }

    private function isSortableActive(): bool
    {
        $sortableField = $this->getCrudConfig()->getSortableField();
        if ($sortableField === null) {
            return false;
        }

        $sorts = $this->getDatasourceParams()->getSorts();
        $primarySort = $sorts[0] ?? null;
        $primarySortField = is_array($primarySort) ? $primarySort[0] : $primarySort;
        $primarySortDir = is_array($primarySort) ? strtoupper($primarySort[1] ?? 'ASC') : 'ASC';

        return $primarySortField === $sortableField && $primarySortDir === 'ASC';
    }

    /** @return Field[] */
    public function getFields(): array
    {
        return $this->fields;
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

    public function setBatchActions(array $actions): self
    {
        $this->batch_actions = array_filter($actions, function (ItemAction|ListAction|DropdownAction $a) {
            return !$a instanceof DropdownAction && $a->isBatch();
        });

        return $this;
    }

    public function getDatasourceParams(): DatasourceParams
    {
        return $this->datasourceParams;
    }

    public function setDatasourceParams(DatasourceParams $datasourceParams): self
    {
        $this->datasourceParams = $datasourceParams;

        return $this;
    }

    public function addFields(array $fields): self
    {
        foreach ($fields as $field) {
            $this->addField($field);
        }

        return $this;
    }

    public function addField(Field $field): self
    {
        $this->fields[] = $field;

        return $this;
    }

    public function add(string $name, ?string $type = null, array $options = []): self
    {
        return $this->addField(Field::new($name, $type, $options));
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
}
