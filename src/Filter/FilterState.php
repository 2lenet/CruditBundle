<?php

namespace Lle\CruditBundle\Filter;

use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Contracts\FilterTypeInterface;
use Lle\CruditBundle\Filter\FilterType\AbstractFilterType;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;
use Lle\CruditUiBundle\Filter\PeriodPreset;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

class FilterState implements ResetInterface
{
    /** Longest value kept, in characters, and longest list of values. */
    private const MAX_LENGTH = 1000;
    private const MAX_ITEMS = EntityFilterType::MAX_IDS;

    private iterable $filtersets;
    private ?array $filterdata;
    private Security $security;
    private RequestStack $requestStack;

    public function __construct(
        iterable $filtersets,
        Security $security,
        RequestStack $requestStack,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->filtersets = $filtersets;
        $this->security = $security;
        $this->filterdata = null;
        $this->requestStack = $requestStack;
    }

    /**
     * Called by the kernel between two requests (long-running workers): the filters of a user must not be
     * served to the next one.
     */
    public function reset(): void
    {
        $this->filterdata = null;
    }

    public function handleRequest(Request $request): void
    {
        $session = $request->getSession();
        $filterdata = $session->get('crudit_filters');

        foreach ($this->filtersets as $filterset) {
            $filterId = $filterset->getId();

            $sessionKey = "crudit_datasourceparams_" . $filterId;

            if (!isset($filterdata[$filterId])) {
                $filterdata[$filterId] = $this->initDefaultData($filterset);
            }

            if ($request->query->get($filterId . '_reset')) {
                $filterdata[$filterId] = $this->initDefaultData($filterset);
                // we remove cached sort & page
                $session->remove($sessionKey);
            } else {
                if ($request->query->get($filterId . '_filter')) {
                    //go back to the first page
                    $params = $session->get($sessionKey);
                    if (isset($params) && isset($params["offset"])) {
                        $params["offset"] = 0;
                        $session->set($sessionKey, $params);
                    }
                }

                $filterdata[$filterId] = $this->applyQuery($filterset, $filterdata[$filterId], $request->query->all());
            }
        }
        $this->filterdata = $filterdata;
        $session->set('crudit_filters', $filterdata);
    }

    /**
     * What the form of one filter sends: `<key>_op`, `<key>_value` (a string, or a list for the boxes of a choice) and
     * the additional keys (`to`, `items`…).
     *
     * - A filter that sends its `_op` is in the form: without `_value`, it is emptied (a list with no box checked sends
     *   nothing).
     * - The operator must be one of those of the type (`getOperators()`, so the ones a project adds to its own filter
     *   type are accepted): with another one, nothing of that filter is kept and it keeps what it had.
     * - A list is joined with commas, the format stored since the 1.x; a value of another shape (an array of arrays) is
     *   ignored, a value is cut to MAX_LENGTH characters, and a list of more than MAX_ITEMS values is ignored (the filter keeps its previous value).
     *
     * @param array<string, mixed> $query the parameters sent (the query string of the request)
     * @param array<string, mixed> $set the data of the filter set
     * @return array<string, mixed>
     */
    private function applyFilterRequest(array $query, array $set, FilterTypeInterface $filterType, string $key): array
    {
        $id = $filterType->getId();
        $operators = array_keys($filterType->getOperators());

        $op = $this->scalar($query[$key . '_op'] ?? null);
        $hasOp = array_key_exists($key . '_op', $query);
        if ($hasOp && $op !== null && $op !== '' && !empty($operators) && !in_array($op, $operators, true)) {
            // A condition the filter does not have: nothing of what this filter sent is kept.
            return $set;
        }
        if ($op !== null && $op !== '') {
            $set[$id]['op'] = $op;
        }

        $keys = array_merge(['value'], method_exists($filterType, 'getAdditionnalKeys') ? $filterType->getAdditionnalKeys() : []);
        foreach ($keys as $name) {
            $name = (string) $name;
            if (array_key_exists($key . '_' . $name, $query)) {
                $value = $this->scalar($query[$key . '_' . $name]);
                if ($value !== null) {
                    $set[$id][$name] = $value;
                }
            } elseif ($hasOp && $name !== 'items') {
                // In the form, with nothing sent: emptied.
                $set[$id][$name] = '';
            }
        }
        // The name of a ready-made period is one of PeriodPreset, or it is dropped (the dates stay). It is dropped too
        // when new dates come without it (an address written by hand): they would no longer be the period.
        if (isset($set[$id]['preset'])) {
            $datesChanged = array_key_exists($key . '_value', $query) || array_key_exists($key . '_to', $query);
            if (PeriodPreset::fromName($set[$id]['preset']) === null || ($datesChanged && !array_key_exists($key . '_preset', $query))) {
                unset($set[$id]['preset']);
            }
        }
        // The labels of the chosen items (`items`, written by the autocomplete of the 1.x) no longer match a value that
        // changed without them: they are rebuilt from the value. That is, they are dropped when
        // - a new value comes without its items, or
        // - the filter is in the form (it sent its `_op`) but sent no value at all (it was emptied).
        if (array_key_exists($key . '_value', $query) ? !array_key_exists($key . '_items', $query) : $hasOp) {
            unset($set[$id]['items']);
        }

        return $set;
    }

    /**
     * A string, or a list of strings joined with commas; null for anything else (the key is then left alone).
     *
     * @param mixed $value
     */
    private function scalar(mixed $value): ?string
    {
        if (is_array($value)) {
            $items = [];
            foreach ($value as $item) {
                if (!is_scalar($item) || is_bool($item)) {
                    return null;
                }
                $items[] = mb_substr((string) $item, 0, self::MAX_LENGTH);
                if (count($items) > self::MAX_ITEMS) {
                    return null;
                }
            }

            return implode(',', $items);
        }
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }

        return mb_substr((string) $value, 0, self::MAX_LENGTH);
    }

    /**
     * What the parameters sent change in the data of a filter set: one filter after the other, those the user may not
     * use are removed.
     *
     * @param array<string, mixed> $data the data of the filter set
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private function applyQuery(FilterSetInterface $filterset, array $data, array $query): array
    {
        foreach ($filterset->getFilters() as $filterType) {
            if ($filterType->getRole() !== null && $this->security->isGranted($filterType->getRole()) === false) {
                unset($data[$filterType->getId()]);
                continue;
            }
            $key = 'filter_' . $filterset->getId() . '_' . $filterType->getId();
            $data = $this->applyFilterRequest($query, $data, $filterType, $key);
        }

        return $data;
    }

    public function getFilterSet(string $filterSetId): ?FilterSetInterface
    {
        foreach ($this->filtersets as $filterset) {
            if ($filterset->getId() === $filterSetId) {
                return $filterset;
            }
        }

        return null;
    }

    /**
     * The data of a filter set built from parameters alone (a form sent, a saved set), as the page would keep them:
     * the same checks, nothing of what was applied before.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function fromQuery(FilterSetInterface $filterset, array $query): array
    {
        return $this->applyQuery($filterset, [], $query);
    }

    /**
     * The data now kept in the session for a filter set.
     *
     * @return array<string, mixed>
     */
    public function getSetData(string $filterSetId): array
    {
        $this->loadData();

        return $this->filterdata[$filterSetId] ?? [];
    }

    /**
     * Replaces the data of a filter set (a saved set recalled): the list goes back to its first page.
     *
     * @param array<string, mixed> $data
     */
    public function replaceSetData(Request $request, string $filterSetId, array $data): void
    {
        $session = $request->getSession();
        $filterdata = $session->get('crudit_filters') ?? [];
        $filterdata[$filterSetId] = $data;
        $session->set('crudit_filters', $filterdata);
        $this->filterdata = $filterdata;

        $sessionKey = 'crudit_datasourceparams_' . $filterSetId;
        $params = $session->get($sessionKey);
        if (isset($params['offset'])) {
            $params['offset'] = 0;
            $session->set($sessionKey, $params);
        }
    }

    public function getData(string $filterSetId, string $filterId): ?array
    {
        $this->loadData();

        return $this->filterdata[$filterSetId][$filterId] ?? null;
    }

    /**
     * Gives the filter its data (the session, else its default), and says in the log when they are ignored: a condition
     * the filter does not have (AbstractFilterType::setData()), as the session of an older version or a getDefault() of
     * the project may give. The filter is then not applied, which the project should know.
     */
    public function applyData(string $filterSetId, FilterTypeInterface $filter): void
    {
        $data = $this->getData($filterSetId, $filter->getId());
        if (!$filter instanceof AbstractFilterType) {
            // A type of the project on the interface alone: its data as they are, as before
            if (method_exists($filter, 'setData')) {
                $filter->setData($data);
            }

            return;
        }
        $filter->setData($data);

        if ($filter->hasUnknownOperator($data)) {
            $this->logger?->warning('The filter "{filter}" of "{filterset}" is ignored: its condition "{op}" is not one of its operators ({operators}).', [
                'filter' => $filter->getId(),
                'filterset' => $filterSetId,
                'op' => (string) ($data['op'] ?? ''),
                'operators' => implode(', ', array_keys($filter->getOperators())),
            ]);
        }
    }

    protected function loadData(): void
    {
        $request = $this->requestStack->getMainRequest();
        if ($this->filterdata === null && $request?->hasSession()) {
            $this->filterdata = $request->getSession()->get('crudit_filters');
        }
    }

    public function initDefaultData(FilterSetInterface $filterset): array
    {
        $filterdata = [];
        foreach ($filterset->getFilters() as $filterType) {
            if ($filterType->getRole() !== null && $this->security->isGranted($filterType->getRole()) === false) {
                continue;
            }
            $data = $filterType->getDefault();
            if ($data !== null && $data !== "") {
                $filterdata[$filterType->getId()] = $data;
            }
        }

        return $filterdata;
    }

    /**
     * @param array|null $filterdata
     */
    public function setFilterdata(?array $filterdata): void
    {
        $this->filterdata = $filterdata;
    }
}
