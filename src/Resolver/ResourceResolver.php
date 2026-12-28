<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Resolver;

use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\ResourceView;
use Symfony\Bundle\SecurityBundle\Security;

class ResourceResolver
{
    private FieldResolver $fieldResolver;
    private Security $security;

    public function __construct(
        FieldResolver $fieldResolver,
        Security $security,
    ) {
        $this->fieldResolver = $fieldResolver;
        $this->security = $security;
    }

    /**
     * @param array<Field|Field[]> $fields the fields, or groups of fields (the sections of a record)
     */
    public function resolve(
        object $resource,
        array $fields,
        DatasourceInterface $datasource,
        ?CrudConfigInterface $crudConfig = null,
    ): ResourceView {
        return new ResourceView(
            $datasource->getIdentifier($resource),
            $resource,
            $this->getFieldViews($fields, $resource, $datasource, $crudConfig)
        );
    }

    public function isFieldGranted(Field $field): bool
    {
        return $field->getRole() === null || $this->security->isGranted($field->getRole());
    }

    /**
     * Keeps the fields the user may see, so that nothing is computed from a field hidden by its role
     * (rupture sorts, totals).
     *
     * @param Field[] $fields
     * @return Field[]
     */
    public function filterFields(array $fields): array
    {
        return array_values(array_filter($fields, fn(Field $field): bool => $this->isFieldGranted($field)));
    }

    /**
     * The keys are kept on purpose: getTotals() and buildTotalFieldViews() read the totals by position,
     * so do not reindex the result.
     *
     * @param array $totalFields shape of CrudConfigInterface::getTotalFields()
     */
    public function filterTotalFields(array $totalFields): array
    {
        return array_filter(
            $totalFields,
            fn(array $total): bool => !($total['field'] ?? null) instanceof Field || $this->isFieldGranted($total['field'])
        );
    }

    /**
     * Names of the fields that the user may not see in any view of the crud (INDEX, SHOW, EDIT...): a field
     * refused in one view is refused everywhere.
     *
     * @return string[]
     */
    public function getDeniedFieldNamesOfCrud(CrudConfigInterface $crudConfig): array
    {
        $fields = [];
        foreach (array_merge($crudConfig::BASIC_FIELDS_KEYS, $crudConfig::ADDITIONAL_FIELDS_KEYS) as $key) {
            $fields = array_merge($fields, array_values($crudConfig->getFields($key)));
        }

        return $this->getDeniedFieldNames($fields);
    }

    /**
     * Names of the fields of a crud that the user may not see.
     *
     * @param array<int|string, Field|Field[]> $fields
     * @return string[]
     */
    public function getDeniedFieldNames(array $fields): array
    {
        $denied = [];
        foreach ($fields as $field) {
            foreach (is_array($field) ? $field : [$field] as $f) {
                if (!$this->isFieldGranted($f)) {
                    $denied[] = $f->getName();
                }
            }
        }

        return $denied;
    }

    private function getFieldViews(
        array $fields,
        object $resource,
        DatasourceInterface $datasource,
        ?CrudConfigInterface $crudConfig = null,
    ): array {
        $fieldViews = [];
        foreach ($fields as $key => $field) {
            if (is_array($field)) {
                if (!array_key_exists($key, $fieldViews)) {
                    $fieldViews[$key] = [];
                }

                foreach ($field as $cardField) {
                    if (is_array($fieldViews[$key]) && $this->isFieldGranted($cardField)) {
                        $fieldViews[$key][] = $this->fieldResolver->resolveView(
                            $cardField,
                            $resource,
                            $datasource,
                            $crudConfig
                        );
                    }
                }
            } else {
                if ($this->isFieldGranted($field)) {
                    $fieldViews[] = $this->fieldResolver->resolveView($field, $resource, $datasource, $crudConfig);
                }
            }
        }

        return $fieldViews;
    }
}
