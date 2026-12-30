<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Builder;

use Symfony\Component\HttpFoundation\Request;

/**
 * The query of the links of a list or of a sublist (sort, pager), and the marker of an element just added under a
 * sublist (lot 3.3.c): FormFactory puts it in the address of the record after an add, SublistFactory reads it to show
 * the form open again, the links drop it.
 */
final class ListLinkQuery
{
    /** In the address of the record after an element is added under a sublist: its form is shown open again. */
    public const ADDED_PARAM = 'crudit_add';

    /**
     * The query of the request, with the tab of a sublist (its tab is not in the address of a record opened on its
     * default tab), without the marker of an element just added (the form would open again).
     *
     * @return array<string, mixed>
     */
    public static function of(?Request $request, ?string $tab): array
    {
        $query = $request?->query->all() ?? [];
        unset($query[self::ADDED_PARAM]);
        if (null !== $tab) {
            $query['tab'] = $tab;
        }

        return $query;
    }
}
