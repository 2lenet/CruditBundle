# Tabs

You can add tabs in the show screen, under the sections of the record: the component `Tabs` of CruditUiBundle (ARIA
pattern: arrows, Home, End; the tabs wrap on a phone). Enable its controller `tabs` in your `assets/controllers.json`.

In your CrudConfig:

```php
public function getTabs(): array
{
    return [
        'tab.name' => [Brick::new()]
    ];
}
```

You may use any brick, several in a tab (an array). Below are common use cases.

## The tab in the address

The tab chosen is in the address, `?tab=<id>`: read by the server, kept up to date when a tab is chosen (without a new
entry in the history), so a reload or a shared link opens the same tab. Link to a tab with the parameter:
`path('app_client_show', {id: client.id, tab: 'history'})`. A tab unknown or refused opens the first one.

The id of a tab is its label without `tab.`, in lower case ASCII, any other character than a letter, a digit, `_` or
`-` replaced by `_` (`tab.history` gives `history`, `tab.Pièces jointes` gives `pieces_jointes`), `_2` after an id
already taken. Give your own with `Tab::setId()` (or the argument `id` of `TabConfig::add()` / `adds()`): letters,
digits, `_` and `-` only, and not the id of another tab, else an `InvalidArgumentException` (a link to the tab would
open another one).

## A counter

A counter after the label ("Parts 3"), computed on the record: give a `Tab` as the value, with `setCount()`. Its
label (not the key of the array) gives its id and its roles.

**Without `setCount()`, a tab that has a sublist counts its elements**: the counter is the number of elements of its
first **granted** sublist, all pages (the count its pager already makes, no other query). `setCount(null)` removes it
(on a `Tab`; the argument `count` of `add()` / `adds()` left null keeps the counter of the sublist).

The counter is computed at each display of the record, for each tab shown: count without loading a collection. Map
the association with `fetch: 'EXTRA_LAZY'` (`->count()` is then a `COUNT` query), or count in a repository.

```php
use Lle\CruditBundle\Brick\TabBrick\Tab;

public function getTabs(): array
{
    return [
        'tab.parts' => Tab::new('tab.parts', [SublistConfig::new('intervention', $this->partCrudConfig)])
            // #[ORM\OneToMany(…, fetch: 'EXTRA_LAZY')] on parts: a COUNT, the parts are not loaded
            ->setCount(fn (Intervention $intervention): int => $intervention->getParts()->count()),
    ];
}
```

## A free content

A `TemplateConfig` renders a template of the project in the tab; it receives `resource` (the `ResourceView`,
`resource.resource` is the entity):

```php
'tab.report' => TemplateConfig::new(['template' => 'intervention/_report.html.twig']),
```

## A form in a tab

A `FormConfig` in a tab, or under a brick of the tab, is sent to its tab (`?tab=<id>` in its action, unless its type
gives an `action`): with errors (422), the page shows it again in its tab. Once saved, when its redirect goes to the
record (`setSuccessRedirectPath($this->getPath(CrudConfigInterface::SHOW))`, or `getAfterEditPath()`), it comes back to
its tab (`?tab=<id>` is added, unless the path gives a `tab`). The tab is given by `TabConfig::addTab()`: a brick added
to a `Tab` after it is not.

```php
'tab.notes' => FormConfig::new()
    ->setForm(ClientNotesType::class)
    ->setSuccessRedirectPath($this->getPath(CrudConfigInterface::SHOW)),
```

## History

When using Gedmo\Loggable, you can use HistoryConfig in tabs. It provides a view of your entity's modifications.

If using the Loggable interface, this tab is automatically added.

```php
use Gedmo\Loggable\Loggable;

public class User implements Loggable
```

Note : if Gedmo ends up using PHP annotations, we may change the HistoryConfig to remove this requirement.

Otherwise, you have to add them like this:

```php
use Lle\CruditBundle\Brick\HistoryBrick\HistoryConfig;

// ...

public function getTabs(): array
{
    return [
        'tab.history' => [
            HistoryConfig::new()
        ]
    ];
}
```

### What it shows

A timeline (the components `Timeline`, `Timeline:Item` and `Diff` of CruditUiBundle), the most recent entry first and
open. An entry is one log entry of Gedmo: the author (initials and name, "Unknown" without one), the date (relative when
recent: "today, 9:30 AM"), its action (a creation, a deletion, a transition of a workflow: the property of its marking
changed), then a button "3 fields" that shows its changes in a table "Field / Before / After". From two authors, a
filter by author. Printed open. Enable the controller `timeline` of `@2lenet/crudit-ui-bundle` in
`assets/controllers.json` (`"fetch": "lazy"`) for the filter.

- **The value before**: Gedmo keeps only the new value of a field. The value before is the last one of the field in
  the previous log entries of the same record: none at the creation, for a field not versioned yet, or when the
  previous entries were deleted.
- **The values**: a date or a number in the format of the locale (a decimal with its scale), a boolean "Yes" or "No"
  (empty without value), a relation its text with a link to its record when its CRUD is known, a state of a workflow
  its label (`wf.state.<place>`). The label of a field is `field.<property>` in the translation domain of the CRUD. A
  field empty before and after (without value at the creation) is left out.
- **Gedmo and DBAL 4**: the `LogEntry` of Gedmo maps its data with the type `array`, removed by DBAL 4. Declare it
  again (see below), or use your own `LogEntry` class, given to `HistoryConfig::setLogEntryClassName()`.

#### The type `array` with DBAL 4

DBAL 3 wrote `ext_log_entries.data` with `serialize()`. A plain `JsonType` cannot read these entries: the tab History
fails on all the history written before DBAL 4. Declare a type that writes JSON and still reads the old entries:

```php
namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

class ArrayType extends JsonType
{
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        // an entry written by DBAL 3: serialize()
        // null written by DBAL 3 (a deletion has no data)
        if ('N;' === $value) {
            return null;
        }
        if (is_string($value) && preg_match('/^a:\d+:\{/', $value)) {
            $data = @unserialize($value, ['allowed_classes' => [\DateTime::class, \DateTimeImmutable::class]]);
            if (is_array($data)) {
                return $data;
            }
        }

        return parent::convertToPHPValue($value, $platform);
    }
}
```

```yaml
# config/packages/doctrine.yaml
doctrine:
    dbal:
        types:
            array: App\Doctrine\ArrayType
```

An object of another class in the old entries is read back as an incomplete object (`__PHP_Incomplete_Class`): add
its class to `allowed_classes` to read it. An enum is read back, and shown by its value.

Or convert the old entries to JSON once, with a migration, and keep a plain `JsonType`.

If you need to add custom history (such as additions/deletions in collections), you have to log it yourself by
creating `LogEntry` entities from Gedmo, for example by implementing your own listener.

If you have some 1-1 relation for an entity you can add some entities to the History tabs: their entries are merged
by date, with the name of their entity in a badge.

Just add a array with the datasource and the getter method to retrieve the entity from the main one.

exemple

```php
'tab.history' => [
    HistoryConfig::new(['otherEntities' => [
        ['datasource' => $this->depistageL1Datasource, 'method' => 'getDepistageL1'],
        ['datasource' => $this->depistageL2Datasource, 'method' => 'getDepistageL2'],
        ['datasource' => $this->bdiDatasource, 'method' => 'getBdi'],
        ['datasource' => $this->l2IADatasource, 'method' => 'getL2IA']
    ]]),
]
```

## Roles

A tab refused to the user is not shown, and its bricks are not built (its form is not bound, its counter not computed).
If you want to limit your tab to a role you can pass a third parameter to the addTabs function like this (or
`Tab::setRole()`)

```php
$tabConf = TabConfig::new();
$tabConf->adds('tab.subResource', [
    SublistConfig::new('resource', $this->subResourceCrudConfig)
        ->setFields($this->subResourceCrudConfig->getFields(CrudConfigInterface::INDEX))
], 'ROLE_TEST');
```

A tab whose role is not granted is not built at all, and neither is a brick of a tab whose own role (`setRole()`) is not granted:
their lists are not queried and their forms are not handled nor saved.
The role of a form brick is checked with the resource (`is_granted(role, resource)`), like its template does,
so that a voter can grant it for one resource only.

**Behavior change (1.23.0):** the role of a brick of a tab (`setRole()`, or the generated one)
is now checked for every type of brick. Before, only the form, sublist, history and template bricks checked it:
a show, list, links, tag or controller brick was displayed to every user who could see the tab.
Grant these roles to the users who must keep seeing these bricks.

### Default roles

A brick of a tab without `setRole()` gets a default role, always (1.24.0).
A tab has no default role: like the parent of a menu, it is displayed when at least one of its bricks is granted,
and hidden when none is. Only a role set with `setRole()` (or the third parameter of `adds()`) is required on the tab itself,
and such a tab stays displayed, empty, when all its bricks are refused.
A form counts when its role is granted for the record; a form under a sublist counts with its sublist only.
A tab whose only bricks are hidden by `displayIf` is still displayed.
`DefaultRoleGenerator::tab()` and `AbstractCrudConfig::getRoleTab()` remain as helpers to build a role for `setRole()`;
nothing checks the generated tab role any more.

| Element | Role | Example |
|---|---|---|
| brick of a tab | `ROLE_<CRUD>_<BRICK TYPE>_<TAB>` | sublist in `tab.infos`: `ROLE_BOOK_SUBLIST_INFOS` |

The brick type is the short name of the brick config without `Config` and `Brick`
(`SublistConfig`: `SUBLIST`, `EntityFileBrickConfig`: `ENTITYFILE`).
Every part is upper case and only keeps letters and digits: `tab.delivery_billing` gives `DELIVERYBILLING`,
so that a role never has more than four parts.
Two bricks of the same type in the same tab share the same role: set one with `setRole()` to tell them apart.
A role set with `setRole()` always wins, so an application can keep its own roles.

A form brick inside a tab is checked with the resource only (`isGranted($role, $resource)`):
a voter can grant it to a user who does not have the bare role (e.g. editing their own record).
A form brick placed directly in the page (outside a `TabConfig`) also requires the bare role, without subject,
like every top-level brick: a voter granting only on the resource is not enough.

## How to display the tab under certain conditions

You can add conditions to the tab, using the resource or not, in order to decide whether to display the tab based on the data or the request.

To do this, simply use `setDisplayIf` (for the data) or `setDisplayIfByRequest` (for the request):

```php
$tabConf = TabConfig::new();
$tabConf->adds('tab.subResource', [
    SublistConfig::new('subResourceField', $this->subResourceCrudConfig)
        ->setFields($this->subResourceCrudConfig->getFields(CrudConfigInterface::INDEX))
        ->setActions($this->subResourceCrudConfig->getItemActions()),
    FormConfig::new()
        ->setForm(SubResourceSublistType::class)
        ->setSublist('subResourceField')
        ->setDatasource($this->subResourceCrudConfig->getDatasource()),
], 'ROLE_RESOURCE_TAB_SUBRESOURCE', fn(Resource $resource) => $resource->isActive(), fn(Request $request) => $request->query->has('actif'));
```

## Sublists

A form of a sublist (`FormConfig::setSublist(<fieldname>)`) goes under the sublist of the same tab on that property,
behind its button "Add", and comes back open once an element is added. See [Sublists](sublist.md).

## Tags

See [Tags](brick/tags.md)
