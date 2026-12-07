<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Contracts;

use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Exporter\ExportParams;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

interface CrudConfigInterface
{
    public const INDEX = 'INDEX';
    public const SHOW = 'SHOW';
    public const EDIT = 'EDIT';
    public const NEW = 'NEW';
    public const DELETE = 'DELETE';
    public const EXPORT = 'EXPORT';
    public const SORT = 'SORT';

    public const ACTION_LIST = 'list';
    public const ACTION_SHOW = 'show';
    public const ACTION_EDIT = 'edit';
    public const ACTION_ADD = 'add';
    public const ACTION_DELETE = 'delete';
    public const ACTION_EXPORT = 'export';

    public const LABEL_ACTION_LIST = 'action.list';

    public const AVERAGE = 'AVG';
    public const COUNT = 'COUNT';
    public const SUM = 'SUM';

    public const EXPRESSION = 'EXPRESSION';

    public const BASIC_FIELDS_KEYS = [
        CrudConfigInterface::INDEX,
        CrudConfigInterface::SHOW,
        CrudConfigInterface::EDIT,
        CrudConfigInterface::NEW,
        CrudConfigInterface::DELETE,
        CrudConfigInterface::EXPORT,
    ];
    public const ADDITIONAL_FIELDS_KEYS = [];

    public const BASIC_ACTIONS_KEYS = [
        CrudConfigInterface::INDEX => CrudConfigInterface::ACTION_LIST,
        CrudConfigInterface::ACTION_SHOW => CrudConfigInterface::ACTION_SHOW,
        CrudConfigInterface::ACTION_EDIT => CrudConfigInterface::ACTION_EDIT,
        CrudConfigInterface::NEW => CrudConfigInterface::ACTION_ADD,
        CrudConfigInterface::ACTION_DELETE => CrudConfigInterface::ACTION_DELETE,
        CrudConfigInterface::ACTION_EXPORT => CrudConfigInterface::ACTION_EXPORT,
    ];

    public function getFields(string $key): array;

    public function getFilterset(): ?FilterSetInterface;

    public function getListActions(): array;

    public function getItemActions(): array;

    public function getShowActions(): array;

    public function getDatasource(): DatasourceInterface;

    /**
     * @param string[]|null $sortableProperties the properties the request may sort on,
     *                                          by default the sortable fields of the INDEX
     */
    public function getDatasourceParams(
        Request $request,
        ?string $sessionKey = null,
        ?array $sortableProperties = null,
    ): DatasourceParams;

    public function getDatasourceParamsKey(): string;

    public function getController(): ?string;

    public function getName(): ?string;

    public function getTitle(string $key): ?string;

    public function getPath(string $context = self::INDEX, array $params = []): Path;

    /** @return BrickConfigInterface[][] */
    public function getBrickConfigs(): array;

    public function getTabs(): array;

    public function getForm(object $resource): ?FormInterface;

    public function getDefaultSort(): array;

    public function getDefaultAutocompleteSort(): ?array;

    public function getExportParams(string $format): ExportParams;

    public function getAfterEditPath(): ?Path;

    public function getNbItems(): int;

    public function getChoicesNbItems(): array;

    public function getTranslationDomain(): string;

    public function fieldsToUpdate(int|string $id): array;

    public function eipToUpdate(int|string $id): array;

    /**
     * Fields that may be modified through the editdata route (edit in place).
     * Any other field sent to editdata is refused (see the lle_crudit.eip_strict parameter).
     *
     * @return Field[]
     */
    public function getEipFields(): array;

    public function getTotalFields(): array;

    public function getRootRoute(): ?string;

    public function getSortableField(): ?string;

    public function getSortableUrl(): ?Path;

    public function getListAutoRefresh(): ?int;

    public function getShowAutoRefresh(): ?int;

    public function getShowNumberFieldGroupsOpened(): ?int;

    public function setParameterBag(ParameterBagInterface $parameterBag): void;

    public function getTabConfig(): ?TabConfig;

    public function getSublistTotalFields(): array;

    public function getCssClassColumnsForm(): string;

    public function getNumberCardsPerRow(): int;

    public function getCssClassColumnsCard(): string;

    public function getCssClassColumnsShow(): string;
}
