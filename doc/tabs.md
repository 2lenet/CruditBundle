# Tabs

You can add tabs in the show screen.

In your CrudConfig:

```php
public function getTabs(): array
{
    return [
        'tab.name' => [Brick::new()]
    ];
}
```

You may use any brick. Below are common use cases.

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

If you need to add custom history (such as additions/deletions in collections), you have to log it yourself by
creating `LogEntry` entities from Gedmo, for example by implementing your own listener.

If you have some 1-1 relation for an entity you can add some entities to the History tabs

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

If you want to limit your tab to a role you can pass a third parameter to the addTabs function like this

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
A tab whose only bricks are forms (checked later with the resource) or hidden by `displayIf` is still displayed.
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
        ->setDatasource($this->subResourceCrudConfig->getDatasource())
        ->setSuccessRedirectPath($this->getPath(CrudConfigInterface::SHOW)),
], 'ROLE_RESOURCE_TAB_SUBRESOURCE', fn(Resource $resource) => $resource->isActive(), fn(Request $request) => $request->query->has('actif'));
```

## Sublists

See [Sublists](sublist.md)

## Tags

See [Tags](brick/tags.md)
