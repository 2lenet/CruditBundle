<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\ShowBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Field\AbstractField;
use Lle\CruditBundle\Registry\FieldRegistry;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The record (lot 3.3.a, brick/show_item): an alert (getShowAlert()), the key information (getShowHighlights()), then
 * the fields, those of no group in a card without title, each group in a section that folds (the first
 * getShowNumberFieldGroupsOpened() open, the others folded). A section has getShowColumns() fields per line, or its
 * own number (getShowSectionColumns()); a field takes more with its option span, a long text the whole line. The
 * sections are in 2 columns on a wide screen as soon as there are 2 with a title (the card without title does not count), a wide one (getShowWideSections()) alone on its
 * line. The status is beside the title
 * (ShowStatus): it is left out of its section. When the element was created and modified is in the header too.
 * Lot 3.3.g: on a record that is its own form (SHOW_FORM), a ShowConfig without fields gives the alert and the key
 * information above the form; a record that would be its own form and is read says why at its top (ShowMode).
 */
class ShowFactory extends AbstractBasicBrickFactory
{
    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        private readonly ShowStatus $showStatus,
        private readonly FieldRegistry $fieldRegistry,
        private readonly ShowMode $showMode,
    ) {
        parent::__construct($resourceResolver, $requestStack);
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (ShowConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $view = new BrickView($brickConfigurator);
        if ($brickConfigurator instanceof ShowConfig) {
            $crudConfig = $brickConfigurator->getCrudConfig();
            $datasource = $brickConfigurator->getDataSource();
            $item = $datasource->get($this->getRequest()->attributes->get('id'));

            $resource = null;
            $sections = [];
            $highlights = [];
            $alert = null;
            $readOnly = null;
            $record = null;
            if ($item !== null) {
                $resource = $this->resourceResolver->resolve(
                    $item,
                    $this->withoutStatus($brickConfigurator, $brickConfigurator->getFields()),
                    $datasource,
                    $crudConfig
                );
                $sections = $this->getSections($resource->getFields(), $crudConfig);
                $keyFields = $this->withoutStatus($brickConfigurator, $crudConfig->getShowHighlights());
                if ($keyFields !== []) {
                    $highlights = $this->resourceResolver->resolve($item, $keyFields, $datasource, $crudConfig)
                        ->getFields();
                }
                $alert = $crudConfig->getShowAlert($item);
                $readOnly = $this->getReadOnly($brickConfigurator, $item);
                $record = $this->getRecord($brickConfigurator, $resource);
            }

            $view
                ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/show_item')
                ->setConfig($brickConfigurator->getConfig($this->getRequest()))
                ->setData([
                    'resource' => $resource,
                    'auto_refresh' => $crudConfig->getShowAutoRefresh(),
                    'number_field_groups_opened' => $crudConfig->getShowNumberFieldGroupsOpened(),
                    'sections' => $sections,
                    'highlights' => $highlights,
                    'alert' => $alert,
                    'read_only' => $readOnly,
                    'record' => $record,
                    'section_columns' => $this->getSectionColumns($sections),
                ]);
        }

        return $view;
    }

    /**
     * A record that would be its own form (lot 3.3.g) and is read: why, said at its top (ShowMode). Null: no reason
     * (a record read by its configuration, or "Edit" hidden by displayIf()).
     *
     * @return array{reason: string, domain: ?string}|null
     */
    private function getReadOnly(ShowConfig $brickConfig, object $item): ?array
    {
        if ($brickConfig->getPageKey() !== CrudConfigInterface::SHOW) {
            return null;
        }
        $decision = $this->showMode->resolve($brickConfig->getCrudConfig(), $item);
        if ($decision->editable || $decision->reason === null) {
            return null;
        }

        return ['reason' => $decision->reason, 'domain' => $decision->reasonDomain];
    }

    /**
     * The record of a CRUD in mode form (lot 3.3.g): its key (<CRUD>-<id of the element>, as the status of
     * field/workflow.html.twig gives it) and the mode shown, the form or read. A transition that changes the mode loads
     * the page again (workflow_controller.js, TraitCrudController::workflowTransition()). Null: a record read by its
     * configuration.
     *
     * @return array{key: string, mode: string}|null
     */
    private function getRecord(ShowConfig $brickConfig, ResourceView $resource): ?array
    {
        $crudConfig = $brickConfig->getCrudConfig();
        if ($crudConfig->getShowMode() !== CrudConfigInterface::SHOW_MODE_FORM) {
            return null;
        }

        return [
            'key' => $crudConfig->getName() . '-' . $resource->getId(),
            'mode' => $brickConfig->getPageKey() === CrudConfigInterface::SHOW_FORM
                ? CrudConfigInterface::SHOW_MODE_FORM
                : CrudConfigInterface::SHOW_MODE_READ,
        ];
    }

    /**
     * The fields without the status, shown beside the title by the header of the page (also from the key
     * information, where it would be shown twice). The status is the one of getFields(SHOW) (ShowStatus::find()),
     * left out by its name: a field of that name is left out of every group, and of the fields of a ShowConfig that
     * are not those of getFields(SHOW) too.
     *
     * @param array<Field|Field[]> $fields
     * @return array<Field|Field[]>
     */
    private function withoutStatus(ShowConfig $brickConfig, array $fields): array
    {
        $crudConfig = $brickConfig->getCrudConfig();
        $status = \in_array($brickConfig->getPageKey(), [CrudConfigInterface::SHOW, CrudConfigInterface::SHOW_FORM], true)
            && $this->showStatus->hasHeader($crudConfig)
            ? $this->showStatus->find($crudConfig)
            : null;
        if ($status === null) {
            return $fields;
        }

        $name = $status->getName();
        $kept = static fn (Field $field): bool => $field->getName() !== $name;
        $result = [];
        foreach ($fields as $key => $field) {
            if (\is_array($field)) {
                $result[$key] = array_values(array_filter($field, $kept));
            } elseif ($kept($field)) {
                $result[$key] = $field;
            }
        }

        return $result;
    }

    /**
     * The sections of the record: a group of getFields(SHOW) is a section with its title (its key, translated),
     * the fields of no group around them make a card without title. A group whose fields are all refused (their
     * role) is not shown; it still counts for getShowNumberFieldGroupsOpened(), so that the same sections are open
     * whatever the rights of the user.
     *
     * @param array<FieldView|FieldView[]> $fields
     * @return list<array{title: ?string, id: ?string, columns: int, open: bool, wide: bool, fields: list<array{view: FieldView, span: int|string|null}>}>
     */
    private function getSections(array $fields, CrudConfigInterface $crudConfig): array
    {
        $columns = $this->checkColumns($crudConfig->getShowColumns(), 'getShowColumns()');
        $sectionColumns = $crudConfig->getShowSectionColumns();
        $wide = $crudConfig->getShowWideSections();
        $opened = $crudConfig->getShowNumberFieldGroupsOpened();

        $sections = [];
        $loose = [];
        $groups = 0;
        $ids = self::sectionIds(
            array_map('strval', array_keys(array_filter($fields, \is_array(...)))),
            (string) $crudConfig->getName(),
        );
        foreach ($fields as $key => $field) {
            if (!\is_array($field)) {
                $loose[] = $field;
                continue;
            }

            if ($loose !== []) {
                $sections[] = $this->section(null, null, $columns, true, false, $loose);
                $loose = [];
            }
            ++$groups;
            if ($field === []) {
                continue;
            }
            $sections[] = $this->section(
                (string) $key,
                $ids[(string) $key] ?? null,
                isset($sectionColumns[$key])
                    ? $this->checkColumns($sectionColumns[$key], 'getShowSectionColumns()[' . $key . ']')
                    : $columns,
                $opened === null || $groups <= $opened,
                \in_array((string) $key, $wide, true),
                $field,
            );
        }
        if ($loose !== []) {
            $sections[] = $this->section(null, null, $columns, true, false, $loose);
        }

        return $sections;
    }

    /**
     * 2 columns on a wide screen as soon as there are 2 sections with a title: the card without title does not count.
     *
     * @param list<array{title: ?string}> $sections
     */
    private function getSectionColumns(array $sections): int
    {
        return \count(array_filter($sections, static fn (array $section): bool => $section['title'] !== null)) > 1 ? 2 : 1;
    }

    /**
     * @param FieldView[] $fields
     * @return array{title: ?string, id: ?string, columns: int, open: bool, wide: bool, fields: list<array{view: FieldView, span: int|string|null}>}
     */
    private function section(?string $title, ?string $id, int $columns, bool $open, bool $wide, array $fields): array
    {
        return [
            'title' => $title,
            'id' => $id,
            'columns' => $columns,
            'open' => $open,
            'wide' => $wide,
            'fields' => array_map(fn (FieldView $view): array => [
                'view' => $view,
                'span' => $this->getSpan($view),
            ], array_values($fields)),
        ];
    }

    /**
     * The ids of the sections, by their key: `crudit-show-` and the key in lower case ASCII letters, digits, `_` and `-` (« Général »
     * gives `crudit-show-general`); `crudit-show-section-<n>` when nothing is left (the n-th group); `-2`, `-3`… after
     * an id already taken (two keys written the same once cleaned, `a b` and `a-b`).
     *
     * The name of the CRUD comes first (`crudit-show-client-general`): two records on a page (tabs) do not share ids.
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    private static function sectionIds(array $keys, string $crud = ''): array
    {
        static $ascii = null;
        $ascii ??= \Transliterator::create('Any-Latin; Latin-ASCII') ?? false;

        $prefix = 'crudit-show-' . ($crud !== '' ? self::slug($crud, $ascii) . '-' : '');
        $ids = [];
        $taken = [];
        foreach ($keys as $n => $key) {
            $slug = self::slug($key, $ascii);
            $id = $prefix . ($slug !== '' ? $slug : 'section-' . ($n + 1));
            $unique = $id;
            for ($i = 2; isset($taken[$unique]); ++$i) {
                $unique = $id . '-' . $i;
            }
            $taken[$unique] = true;
            $ids[$key] = $unique;
        }

        return $ids;
    }

    private static function slug(string $text, \Transliterator|false $ascii): string
    {
        $text = $ascii instanceof \Transliterator ? (string) $ascii->transliterate($text) : $text;

        return strtolower(trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $text), '-'));
    }

    /** The option span of the field, else the whole line for a long text (AbstractField::isWide()) */
    private function getSpan(FieldView $view): int|string|null
    {
        $options = $view->getOptions();
        $span = \is_array($options) ? ($options['span'] ?? null) : null;
        if ($span !== null) {
            return $span;
        }

        $type = $view->getField()->getType();
        try {
            $field = $type !== null ? $this->fieldRegistry->get($type) : null;
        } catch (CruditException) {
            $field = null;
        }

        return $field instanceof AbstractField && $field->isWide() ? 'full' : null;
    }

    private function checkColumns(mixed $columns, string $source): int
    {
        if (!\is_int($columns) || $columns < 1 || $columns > 4) {
            throw new CruditException(sprintf(
                'The fields per line of a record are 1 to 4, %s given by %s.',
                get_debug_type($columns) === 'int' ? $columns : get_debug_type($columns),
                $source,
            ));
        }

        return $columns;
    }
}
