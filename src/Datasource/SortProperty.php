<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Datasource;

use Lle\CruditBundle\Dto\Field\Field;

/**
 * Rules of a sort that comes from the request: a property path of a sortable column and an ASC/DESC order.
 */
final class SortProperty
{
    public const FIELD_PATTERN = '/^[a-z_]\w*(\.[a-z_]\w*)*$/i';
    public const ORDERS = ['ASC', 'DESC'];

    /**
     * @return string|null the order in upper case, or null if it is not ASC or DESC
     */
    public static function normalizeOrder(?string $order): ?string
    {
        $order = strtoupper((string)$order);

        return in_array($order, self::ORDERS, true) ? $order : null;
    }

    /**
     * Properties of the sort links of a list: the name of a sortable field and its sortProperty option
     * (the sublists link the name, the lists the sortProperty), plus the field of the drag and drop sort.
     *
     * @param array $fields the fields of a list, other values (groups of fields) are ignored
     * @return string[]
     */
    public static function sortablePropertiesOf(array $fields, ?string $sortableField = null): array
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
}
