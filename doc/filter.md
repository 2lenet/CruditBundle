# Filters

How to make filters on lists

**1. In the DataSource.php file linked to your entity**

```php
/**
 * @required
 */
public function setFilterset(YourCrudFilterset $filterset)
{
    $this->filterset = $filterset;
}
```

> :warning: **The PHPDoc `@required` is mandatory, otherwise the method will be ignored.**

**2. Then, create the file `YourCrudFilterset.php` that you declared as a parameter above**

In the `getFilters()` method, you can declare the desired filters

```php
<?php

namespace App\Crudit\Datasource\Filterset;

use Lle\CruditBundle\Datasource\AbstractFilterSet;
use Lle\CruditBundle\Filter\FilterType\StringFilterType;
use Lle\CruditBundle\Filter\FilterType\NumberFilterType;

class YourCrudFilterset extends AbstractFilterSet
{
    public function getFilters(): array
    {
        return [
            StringFilterType::new('numeroFiche'),
            NumberFilterType::new('poidsFruit')
        ];
    }
}
```

For the `EntityFilterType` you must define three parameters => the field, the class and the autocomplete route (data feed):

```php
<?php

namespace App\Crudit\Datasource\Filterset;

use Lle\CruditBundle\Datasource\AbstractFilterSet;
use Lle\CruditBundle\Filter\FilterType\EntityFilterType;

class YourCrudFilterset extends AbstractFilterSet
{
    public function getFilters(): array
    {
        return [
            EntityFilterType::new('user', User::class, 'app_crudit_user_autocomplete'),
        ];
    }
}
```

For the `WorkflowFilterType` you must define 2 parameters => the field and the workflow:

```php
<?php

namespace App\Crudit\Datasource\Filterset;

use Lle\CruditBundle\Datasource\AbstractFilterSet;
use Lle\CruditBundle\Filter\FilterType\WorkflowFilterType;

class YourCrudFilterset extends AbstractFilterSet
{
    public function __construct(
        protected WorkflowInterface $orderStateMachine,
    ) {
    }

    public function getFilters(): array
    {
        return [
            WorkflowFilterType::new('status', $this->orderStateMachine),
        ];
    }
}
```

**3. (Optional) Changing the amount displayed**

By default, 4 filters are displayed. If you want to show more or less, override `getNumberDisplayed` in your FilterSet :

```php
public function getNumberDisplayed(): int
{
    return 8;
}
```

**4. (Optional) Add default values**

You can set a default value for your filter. To do this, simply add the setDefault method to your filter :

```php
public function getFilters(): array
{
    return [
        BooleanFilterType::new('actif')->setDefault(['op' => 'eq', 'value' => 'true']),
    ];
}
```

To configure the default values for an `EntityFilterType`, you must first create 2 tables.
One containing the id and text (toString) of each of your default values and the other with the id of each of your default values.
Then, in the `setDefault` method, you need to configure 3 pieces of data:
    - op
    - items (json)
    - value

```php
public function getFilters(): array
{
    $result = $this->em->getRepository(YourEntity::class)->findBy(['code' => ['A', 'B']]);

    $items = [];
    $idItems = [];
    foreach ($results as $result) {
        $items[] = [
            'id' => $result->getId(),
            'text' => $result->getCode() . ' - ' . $result->getLibelle(),
        ];
        $idItems[] = $result->getId();
    }

    return [
        EntityFilterType::new('yourField', YourEntity::class)->setDefault([
            'op' => 'eq',
            'items' => json_encode($items),
            'value' => implode(',', $idItems),
        ]),
    ];
}
```

**5. (Optional) Add additionnal fields**

You can configure the filter to search across multiple fields like this (this works for all filter types):

```php
class YourCrudFilterset extends AbstractFilterSet
{
    public function getFilters(): array
    {
        return [
            StringFilterType::new('firstname')
                ->setAdditionnalFields(['lastname']),
            EntityFilterType::new('deliveryAddress', Address::class, 'app_crudit_address_autocomplete')
                ->setAdditionnalFields(['billingAddress']),
        ];
    }
}
```

**6. (Optional) Add additionnal conditions**

If you need to search data with specific conditions, you can configure the `applyAdditionnalConditions` method on your custom filter:

```php
class YourCustomFilterType extends EntityFilterType
{
    public static function new(string $fieldname): self
    {
        return new self($fieldname);
    }

    public function applyAdditionnalConditions(QueryBuilder $queryBuilder): void
    {
        $queryBuilder
            ->andWhere('root.actif = :actif')
            ->setParameter('actif', true);
    }

    public function getStateTemplate(): string
    {
        return '@LleCrudit/filter/state/entity_filter.html.twig';
    }

    public function getTemplate(): string
    {
        return '@LleCrudit/filter/type/entity_filter.html.twig';
    }
}
```

**Available filter types :**

- StringFilterType : simple string search. Use `->setSearchInTranslations(true)` to also search in the Gedmo translations of the field (disabled by default): `StringFilterType::new('label')->setSearchInTranslations(true)`. The field must be `#[Gedmo\Translatable]` in an entity with its own translation table (`#[Gedmo\TranslationEntity]` on a personal translation, e.g. `produit_translation`); other fields are only searched in the column. Positive operators match the field OR a translation, negative operators (not equal, does not contain) require the field AND every translation not to match. Translations of all locales are searched. Each translated field adds a subquery on the translation table: an index on `(object_id, field)` of this table is recommended.
- BooleanFilterType : true/false/both values
- ChoiceFilterType : a select
- EntityFilterType : autocomplete select for entities. The selected ids come from the URL or the session. To display their labels, only the numeric ids are read, at most 100 (`RouteFilteredLinkExtension::MAX_FILTER_IDS`), in one query, and the unknown ones are ignored. The filter itself still applies to all the selected ids.
- DateFilterType : simple dates
- DateTimeFilterType : simple datetimes
- PeriodeFilterType : date ranges
- NumberFilterType : simple number search
- NumberRangeFilterType : number ranges
- WorkflowFilterType : for Symfony workflows (see Workflow doc)
