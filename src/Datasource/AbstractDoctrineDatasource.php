<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Datasource;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ObjectRepository;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\Contracts\GroupedTotalsInterface;
use Lle\CruditBundle\Contracts\QueryAdapterInterface;
use Lle\CruditBundle\Exception\BadConfigException;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Field\DoctrineEntityField;
use Lle\CruditBundle\Field\EmailField;
use Lle\CruditBundle\Field\TelephoneField;
use Lle\CruditBundle\Filter\FilterState;
use Symfony\Component\PropertyAccess\PropertyAccess;

abstract class AbstractDoctrineDatasource implements DatasourceInterface, GroupedTotalsInterface
{
    private const NULLS_LAST_ALIAS = 'crudit_sortable_null_position';

    protected EntityManagerInterface $entityManager;
    protected ?FilterSetInterface $filterset;
    protected FilterState $filterState;
    protected array $searchFields = [];

    public function __construct(EntityManagerInterface $entityManager, FilterState $filterState)
    {
        $this->entityManager = $entityManager;
        $this->filterset = null;
        $this->filterState = $filterState;

        $entityClass = $this->getClassName();

        $this->searchFields = array_merge($this->searchFields, static::getInitSearchFields($entityClass));
    }

    public static function getInitSearchFields(string $entityClass): array
    {
        $searchFields = [];

        if (property_exists($entityClass, 'libelle')) {
            $searchFields[] = "libelle";
        }

        if (property_exists($entityClass, 'code')) {
            $searchFields[] = "code";
        }

        if (property_exists($entityClass, 'name')) {
            $searchFields[] = "name";
        }

        if (property_exists($entityClass, 'label')) {
            $searchFields[] = "label";
        }

        if (property_exists($entityClass, 'nom')) {
            $searchFields[] = "nom";
        }

        return $searchFields;
    }

    abstract public function getClassName(): string;

    public function get($id): ?object
    {
        return $this->getRepository()->find($id);
    }

    private function getRepository(): ObjectRepository
    {
        /** @var class-string $className */
        $className = $this->getClassName();

        return $this->entityManager->getRepository($className);
    }

    public function list(?DatasourceParams $requestParams): iterable
    {
        $qb = $this->buildQueryBuilder($requestParams);
        $qb->distinct();
        $this->applyFilters($qb, $requestParams);
        $this->applyLimit($qb, $requestParams);
        $this->applyOrders($qb, $requestParams);
        $this->applyOffset($qb, $requestParams);

        return $qb->getQuery()->execute();
    }

    public function buildQueryBuilder(?DatasourceParams $requestParams): QueryBuilder
    {
        /** @var EntityRepository $repository */
        $repository = $this->getRepository();

        $qb = $repository->createQueryBuilder("root");

        /** @var class-string $className */
        $className = $this->getClassName();

        $metadata = $this->entityManager->getClassMetadata($className);
        if ($requestParams) {
            $i = 0;
            foreach ($requestParams->getFilters() as $filter) {
                $alias = $filter->getAlias() ?? "root";
                $field = $alias . "." . $filter->getField();

                if (
                    $metadata->hasAssociation($filter->getField())
                    && $metadata->getAssociationMapping($filter->getField())["type"] === ClassMetadata::MANY_TO_MANY
                ) {
                    // it's a ManyToMany, we need to join.
                    $joinAlias = $alias . "_" . $filter->getField();
                    $qb->join($alias . "." . $filter->getField(), $joinAlias);
                    $field = $joinAlias;
                }

                $parameterName = "filter_" . $filter->getAlias() . "_" . $i;
                if ($filter->getOperator() === "IN" || $filter->getOperator() === "NOT IN") {
                    $qb->andWhere($field . " " . $filter->getOperator() . "(:$parameterName)");
                } else {
                    $qb->andWhere($field . " " . $filter->getOperator() . " :$parameterName");
                }

                $qb->setParameter($parameterName, $filter->getValue());

                $i++;
            }
        }

        return $qb;
    }

    protected function applyFilters(QueryBuilder $qb, ?DatasourceParams $requestParams): void
    {
        if ($this->filterset && $requestParams?->isEnableFilters()) {
            foreach ($this->filterset->getFilters() as $filter) {
                $filter->setData($this->filterState->getData($this->filterset->getId(), $filter->getId()));
                $filter->apply($qb);
            }
        }
    }

    protected function addOrderBy(QueryBuilder $qb, string $column, ?string $order): void
    {
        $order = SortProperty::normalizeOrder($order);

        if (str_contains($column, '(')) {
            $qb->addOrderBy($column, $order);

            return;
        }

        // parts (e.g. : user.post.title => [user, post, title]
        $fields = explode(".", $column);

        // join alias
        $alias = null;

        // column to join (i.e. root.user, user.post, etc.)
        $join = $qb->getRootAliases()[0];

        $field = array_shift($fields);

        // while we aren't at the last part
        while (!empty($fields)) {
            $alias = $alias ? $alias . "_" . $field : $field;

            if (!in_array($alias, $qb->getAllAliases())) {
                $qb->leftJoin($join . "." . $field, $alias);
            }

            $join = $alias;
            $field = array_shift($fields);
        }

        /** @var class-string $className */
        $className = $this->getClassName();

        $metadata = $this->entityManager->getClassMetadata($className);

        if (
            $metadata->hasAssociation($field)
            && ($metadata->getAssociationMapping($field)["type"] & ClassMetadata::TO_MANY)
        ) {
            $alias = $alias . "_" . $field;
            $qb->leftJoin("$join.$field", $alias);
            $qb->addGroupBy($join);
            $qb->addOrderBy("COUNT($alias)", $order);
        } else {
            $qb->addOrderBy("$join.$field", $order);
        }
    }

    /**
     * @return string[]
     * @throws BadConfigException
     */
    protected function getAutocompleteSearchFields(): array
    {
        if (count($this->searchFields) == 0) {
            throw new BadConfigException('No searchFields found');
        }

        return $this->searchFields;
    }

    public function autocompleteQuery(
        string $queryTerm,
        array $sorts,
        ?DatasourceParams $requestParams = null,
    ): iterable {
        $qb = $this->buildQueryBuilder($requestParams);

        $qb = $this->initializeAutocompleteQueryBuilder($qb, $queryTerm);

        foreach ($sorts as $sort) {
            $this->addOrderBy($qb, $sort[0], $sort[1]);
        }
        if ($requestParams) {
            if ($requestParams->getLimit()) {
                $qb->setMaxResults($requestParams->getLimit());
            }
            if ($requestParams->getOffset()) {
                $qb->setFirstResult($requestParams->getOffset());
            }
        }

        return $qb->getQuery()->execute();
    }

    public function autocompleteCountQuery(string $queryTerm): int
    {
        $qb = $this->buildQueryBuilder(null);
        $qb->select('count(DISTINCT(root.id))');

        $qb = $this->initializeAutocompleteQueryBuilder($qb, $queryTerm);

        return intval($qb->getQuery()->getSingleScalarResult());
    }

    public function initializeAutocompleteQueryBuilder(QueryBuilder $qb, string $queryTerm): QueryBuilder
    {
        $terms = array_filter(explode(' ', $queryTerm));

        foreach ($terms as $key => $term) {
            $parts = [];
            foreach ($this->getAutoCompleteSearchFields() as $field) {
                $param = 'autocomplete_' . $key . '_' . str_replace('.', '_', $field);
                $parts[] = 'root.' . $field . ' LIKE :' . $param . " ESCAPE '\\'";
                $qb->setParameter($param, '%' . addcslashes($term, '%_\\') . '%');
            }

            if ($parts) {
                $qb->andWhere(implode(' OR ', $parts));
            }
        }

        return $qb;
    }

    public function count(?DatasourceParams $requestParams): int
    {
        $qb = $this->buildQueryBuilder($requestParams);
        $qb->select('count(DISTINCT(root.id))');

        $this->applyFilters($qb, $requestParams);

        return intval($qb->getQuery()->getSingleScalarResult());
    }

    public function delete($id): bool
    {
        /** @var class-string $className */
        $className = $this->getClassName();

        $resource = $this->entityManager->find($className, $id);
        if ($resource) {
            $this->entityManager->remove($resource);
            $this->entityManager->flush();

            return true;
        }

        return false;
    }

    public function put($id, array $data): ?object
    {
        return $this->newInstance();
    }

    public function newInstance(): object
    {
        $class = $this->getClassName();

        return new $class();
    }

    public function patch($id, array $data): ?object
    {
        return $this->newInstance();
    }

    public function setSearchFields(array $fields): self
    {
        $this->searchFields = $fields;

        return $this;
    }

    public function save(object $resource): bool
    {
        $this->entityManager->persist($resource);
        $this->entityManager->flush();

        return true;
    }

    public function getType(string $property, object $resource): string
    {
        $metadata = $this->entityManager->getClassMetadata(get_class($resource));

        if (in_array($property, ['email', 'mail'])) {
            return EmailField::class;
        }

        if (in_array($property, ['tel', 'telephone', 'mobile', 'portable', 'telephoneMobile'])) {
            return TelephoneField::class;
        }

        $type = $metadata->getTypeOfField($property);
        if ($type === null) {
            if (isset($metadata->getAssociationMappings()[$property])) {
                $type = DoctrineEntityField::class;
            } else {
                $type = "string";
            }
        }

        return $type;
    }

    public function getIdentifier(object $resource): string
    {
        $identifierValue = '';
        $metadata = $this->entityManager->getClassMetadata(get_class($resource));
        foreach ($metadata->getIdentifier() as $identifier) {
            $identifierValue .= $metadata->getIdentifierValues($resource)[$identifier];
        }

        return $identifierValue;
    }

    public function getAssociationFieldName(string $className): ?string
    {
        /** @var class-string $classname */
        $classname = $this->getClassName();

        $metadata = $this->entityManager->getClassMetadata($classname);
        foreach ($metadata->getAssociationMappings() as $associationMapping) {
            if ($associationMapping['targetEntity'] === $className) {
                return $associationMapping['fieldName'];
            }
        }

        return null;
    }

    public function isEntity(string $field): bool
    {
        /** @var class-string $className */
        $className = $this->getClassName();

        $associations = $this->entityManager->getClassMetadata($className)->associationMappings;

        return array_key_exists($field, $associations);
    }

    public function createQuery(string $alias): QueryAdapterInterface
    {
        /** @var EntityRepository $repository */
        $repository = $this->getRepository();

        return new DoctrineQueryAdapter($repository->createQueryBuilder($alias));
    }

    public function getFilterset(): ?FilterSetInterface
    {
        return $this->filterset;
    }

    public function fillFromData(object $item, array $data, array $params = []): void
    {
        $propertyAccessor = PropertyAccess::createPropertyAccessorBuilder()
            ->getPropertyAccessor();

        foreach ($data as $field => $value) {
            if ($field === "id") {
                continue;
            }

            if ($value === "") {
                $value = null;
            } else {
                /** @var class-string $className */
                $className = $this->getClassName();

                if ($this->isEntity($field)) {
                    $associations = $this->entityManager->getClassMetadata(
                        $className
                    )->associationMappings;

                    /** @var class-string $entityName */
                    $entityName = $associations[$field]["targetEntity"];

                    // find() and not getReference(): an unknown id is refused, and the entity is read
                    // from the database with the Doctrine SQL filters, unless it is already managed
                    // (loaded earlier in the request): find() then returns it without a query
                    $id = $value;
                    $value = $this->entityManager->find($entityName, $id);

                    if ($value === null) {
                        throw new CruditException(sprintf(
                            'Entity %s with id "%s" not found.',
                            $entityName,
                            is_scalar($id) ? $id : get_debug_type($id),
                        ));
                    }
                } else {
                    $fields = $this->entityManager->getClassMetadata($className);
                    $type = $fields->fieldMappings[$field]['type'];

                    if (
                        $params
                        && array_key_exists($field, $params['options'])
                        && $params['options'][$field]['currency'] === 'currency_int'
                    ) {
                        $type = 'currency_int';
                    }

                    switch ($type) {
                        case "date":
                        case "datetime":
                            $value = new \DateTime($value);
                            break;
                        case "integer":
                        case "smallint":
                            $value = (int)$value;
                            break;
                        case "currency_int":
                            $value = (int)($value * 100);
                            break;
                        case "float":
                            $value = (float)$value;
                            break;
                        case "string":
                        case "text":
                        case "decimal":
                        default:
                            // do nothing
                    }
                }
            }
            $propertyAccessor->setValue($item, $field, $value);
        }
    }

    public function editData(string $id, array $data): bool
    {
        $item = $this->get($id);

        if ($item) {
            $this->fillFromData($item, $data);
            if (!$this->save($item)) {
                return false;
            }

            return true;
        }

        return false;
    }

    public function getTotals(?DatasourceParams $requestParams, array $fields): iterable
    {
        $matchingIds = $this->getFilteredIds($requestParams);

        /** @var EntityRepository $repository */
        $repository = $this->getRepository();
        $qb = $repository->createQueryBuilder('root');

        if (empty($matchingIds)) {
            $qb->andWhere('root.id IS NULL');
        } else {
            $qb->andWhere('root.id IN (:_matching_ids)')
                ->setParameter('_matching_ids', $matchingIds);
        }

        foreach ($fields as $field => $data) {
            $expression = $this->buildAggregateExpression($field, $data);
            if ($field === array_key_first($fields)) {
                $qb->select($expression);
            } else {
                $qb->addSelect($expression);
            }
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    /** @return int[] */
    protected function getFilteredIds(?DatasourceParams $requestParams): array
    {
        $filterQb = $this->buildQueryBuilder($requestParams);
        $this->applyFilters($filterQb, $requestParams);
        $filterQb->select('root.id');

        $rows = $filterQb->getQuery()->getScalarResult();

        return array_unique(array_column($rows, 'id'));
    }

    public function getGroupedTotals(
        ?DatasourceParams $requestParams,
        array $fields,
        string $ruptFieldPath,
        ?string $ruptDateFormat = null,
    ): array {
        $matchingIds = $this->getFilteredIds($requestParams);

        if (empty($matchingIds)) {
            return [];
        }

        /** @var EntityRepository $repository */
        $repository = $this->getRepository();
        $qb = $repository->createQueryBuilder('root');
        $qb
            ->andWhere('root.id IN (:_matching_ids)')
            ->setParameter('_matching_ids', $matchingIds);

        [$selectExpr, $groupByExpr] = $this->buildRuptGroupExpression($qb, $ruptFieldPath, $ruptDateFormat);

        $qb->select($selectExpr . ' AS _rupt_key');

        $i = 1;
        foreach ($fields as $field => $data) {
            $qb->addSelect($this->buildAggregateExpression($field, $data) . ' AS _agg_' . $i);
            $i++;
        }

        $qb->groupBy($groupByExpr);

        $rows = $qb->getQuery()->getScalarResult();

        $result = [];
        $fieldCount = count($fields);
        foreach ($rows as $row) {
            $groupKey = (string) $row['_rupt_key'];
            $totals = [];
            for ($j = 1; $j <= $fieldCount; $j++) {
                $totals[$j] = $row['_agg_' . $j];
            }

            $result[$groupKey] = $totals;
        }

        return $result;
    }

    private function buildAggregateExpression(string $field, array $data): string
    {
        if ($data['type'] === CrudConfigInterface::EXPRESSION) {
            return $data['expression'];
        }

        return $data['type'] . '(root.' . $field . ')';
    }

    /** @return array{0: string, 1: string} */
    protected function buildRuptGroupExpression(QueryBuilder $qb, string $fieldPath, ?string $dateFormat): array
    {
        $parts = explode('.', $fieldPath);
        $field = array_pop($parts);

        if ($field === '') {
            return ["root.$fieldPath", "root.$fieldPath"];
        }

        $rootAlias = $qb->getRootAliases()[0];
        $joinAlias = $rootAlias;

        foreach ($parts as $segment) {
            $newAlias = '_rupt_' . $segment;
            if (!in_array($newAlias, $qb->getAllAliases())) {
                $qb->leftJoin($joinAlias . '.' . $segment, $newAlias);
            }

            $joinAlias = $newAlias;
        }

        if ($dateFormat !== null) {
            $sqlFormat = RuptDateFormat::toSql($dateFormat);
            $expr = "DATE_FORMAT($joinAlias.$field, '$sqlFormat')";

            return [$expr, '_rupt_key'];
        }

        /** @var class-string $className */
        $className = $this->getClassName();
        $metadata = $this->entityManager->getClassMetadata($className);

        if ($joinAlias === $rootAlias && $metadata->hasAssociation($field)) {
            return ["IDENTITY($joinAlias.$field)", "$joinAlias.$field"];
        }

        return ["$joinAlias.$field", "$joinAlias.$field"];
    }

    public function applyLimit(QueryBuilder $qb, ?DatasourceParams $requestParams): void
    {
        if ($requestParams && $requestParams->getLimit()) {
            $qb->setMaxResults($requestParams->getLimit());
        }
    }

    public function applyOrders(QueryBuilder $qb, ?DatasourceParams $requestParams): void
    {
        if ($requestParams) {
            $sortableField = $requestParams->getSortableField();
            foreach ($requestParams->getSorts() as $sort) {
                if ($sortableField !== null && $sort[0] === $sortableField) {
                    $this->addNullsLastOrderBy($qb, $sortableField, $sort[1]);
                }
                $this->addOrderBy($qb, $sort[0], $sort[1]);
            }
        }
    }

    /**
     * Lists the empty positions of the drag-to-sort field last (first in descending order), whatever the
     * database: MySQL lists NULL first in ascending order, PostgreSQL and Oracle last. The expression is a
     * hidden select so that it can be ordered by in a DISTINCT query. A NOT NULL column has no empty
     * position: it is left out, so that the database can still use the column's index.
     */
    protected function addNullsLastOrderBy(QueryBuilder $qb, string $sortField, ?string $order): void
    {
        /** @var class-string $className */
        $className = $this->getClassName();
        $metadata = $this->entityManager->getClassMetadata($className);
        if ($metadata->hasField($sortField) && !$metadata->isNullable($sortField)) {
            return;
        }

        $field = $qb->getRootAliases()[0] . '.' . $sortField;

        $qb->addSelect('CASE WHEN ' . $field . ' IS NULL THEN 1 ELSE 0 END AS HIDDEN ' . self::NULLS_LAST_ALIAS)
            ->addOrderBy(self::NULLS_LAST_ALIAS, $order);
    }

    public function applyOffset(QueryBuilder $qb, ?DatasourceParams $requestParams): void
    {
        if ($requestParams && $requestParams->getOffset()) {
            $qb->setFirstResult($requestParams->getOffset());
        }
    }

    public function setFilterState(array $filterState): self
    {
        $this->filterState->setFilterdata($filterState);

        return $this;
    }

    public function getTags(object $resource): iterable
    {
        return ['tags' => [], 'currentTags' => []];
    }

    /**
     * The list may be filtered or paginated: only the displayed rows are received. They swap the positions
     * they already held among themselves, so the hidden rows keep theirs. When a position is empty or
     * duplicated, the displayed row takes the next value and the hidden rows from that value on are pushed
     * down by one, so their order relative to the displayed rows is kept.
     */
    public function applySort(array $ids, string $sortField): void
    {
        // The hidden rows are shifted by bulk updates, run before flush(): both must succeed or fail together.
        // wrapInTransaction() flushes the reordered rows before committing.
        $this->entityManager->wrapInTransaction(function () use ($ids, $sortField): void {
            $this->applySortInTransaction($ids, $sortField);
        });
    }

    /** @param array<int, int|string> $ids */
    private function applySortInTransaction(array $ids, string $sortField): void
    {
        $accessor = PropertyAccess::createPropertyAccessor();

        $ids = array_values(array_unique($ids));
        $entities = [];
        foreach ($ids as $id) {
            $entity = $this->get($id);
            if ($entity !== null) {
                $entities[] = $entity;
            }
        }

        $currentPositions = array_map(
            static function (object $entity) use ($accessor, $sortField): ?int {
                $position = $accessor->getValue($entity, $sortField);

                // Integer positions are expected: a decimal one is truncated and may then be shifted.
                return $position === null ? null : (int)$position;
            },
            $entities
        );

        foreach ($this->distributePositions($currentPositions, $ids, $sortField) as $index => $position) {
            $accessor->setValue($entities[$index], $sortField, $position);
        }
    }

    /**
     * Whether a row that is not displayed, i.e. not in $ids, holds this position.
     *
     * @param array<int, int|string> $ids
     */
    protected function isPositionHeldByHiddenRow(array $ids, string $sortField, int $position): bool
    {
        $field = 'root.' . $sortField;

        $count = $this->createHiddenRowsQueryBuilder($ids)
            ->select('COUNT(root.id)')
            ->andWhere($field . ' = :position')
            ->setParameter('position', $position)
            ->getQuery()
            ->getSingleScalarResult();

        return (int)$count > 0;
    }

    /**
     * The position following those of the rows that are not displayed, i.e. not in $ids; 0 when none has one.
     *
     * @param array<int, int|string> $ids
     */
    protected function getPositionAfterHiddenRows(array $ids, string $sortField): int
    {
        $maxPosition = $this->createHiddenRowsQueryBuilder($ids)
            ->select('MAX(root.' . $sortField . ')')
            ->getQuery()
            ->getSingleScalarResult();

        return $maxPosition === null ? 0 : (int)$maxPosition + 1;
    }

    /**
     * Pushes down by one the rows that are not displayed, i.e. not in $ids, from this position on.
     *
     * @param array<int, int|string> $ids
     */
    protected function shiftHiddenPositionsFrom(array $ids, string $sortField, int $position): void
    {
        $field = 'root.' . $sortField;

        $this->createHiddenRowsQueryBuilder($ids)
            ->update()
            ->set($field, $field . ' + 1')
            ->andWhere($field . ' >= :position')
            ->setParameter('position', $position)
            ->getQuery()
            ->execute();
    }

    /** @param array<int, int|string> $ids */
    private function createHiddenRowsQueryBuilder(array $ids): QueryBuilder
    {
        /** @var EntityRepository $repository */
        $repository = $this->getRepository();

        return $repository->createQueryBuilder('root')
            ->where('root.id NOT IN (:ids)')
            ->setParameter('ids', $ids);
    }

    /**
     * Sorted, strictly increasing positions taken from the current ones. Empty positions come last, as in
     * the list: after the hidden rows when no displayed row has a position. Duplicates and empty positions
     * take the next value; if a hidden row holds that value, the hidden rows from there on are pushed down
     * by one, along with the current positions not used yet.
     *
     * @param array<int, int|null> $currentPositions
     * @param array<int, int|string> $ids
     *
     * @return int[]
     */
    private function distributePositions(array $currentPositions, array $ids, string $sortField): array
    {
        $knownPositions = array_values(array_filter(
            $currentPositions,
            static fn (?int $position): bool => $position !== null
        ));
        sort($knownPositions);

        $positions = [];
        $previousPosition = null;
        foreach (array_keys($currentPositions) as $index) {
            $position = $knownPositions[$index] ?? null;
            if ($position === null && $previousPosition === null) {
                $position = $this->getPositionAfterHiddenRows($ids, $sortField);
            } elseif ($position === null || ($previousPosition !== null && $position <= $previousPosition)) {
                $position = $previousPosition + 1;
                if ($this->isPositionHeldByHiddenRow($ids, $sortField, $position)) {
                    $this->shiftHiddenPositionsFrom($ids, $sortField, $position);
                    $knownPositions = self::shiftPositionsFrom($knownPositions, $index + 1, $position);
                }
            }
            $positions[] = $position;
            $previousPosition = $position;
        }

        return $positions;
    }

    /**
     * @param int[] $positions
     *
     * @return int[]
     */
    private static function shiftPositionsFrom(array $positions, int $fromIndex, int $fromPosition): array
    {
        foreach ($positions as $index => $position) {
            if ($index >= $fromIndex && $position >= $fromPosition) {
                $positions[$index] = $position + 1;
            }
        }

        return $positions;
    }
}
