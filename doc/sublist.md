# How to add sub-lists in your show page

In your src/Crudit/Config/EntityCrudConfig.php, add the getTabs() method allowing you to easily add as many
tabs as you want.

```php
    public function getTabs(): array
    {
        return [
            "tab.contacts" => SublistConfig::new('societe', $this->contactCrudConfig)
                ->setFields($this->getContactsFields()),
            "tab.societesLinked" => SublistConfig::new('parent', $this)
                ->setFields($this->getParentFields()),
            "tab.produits" => SublistConfig::new('societe', $this->objetCrudConfig)
                ->setFields($this->getObjetFields())
        ];
    }
```

The name you specify in the SublistConfig::new() is the mappedBy annotation of your relation.
_Example :_ here, we add all the contacts linked to a societe. In our entity Societe, we have an attribute $contacts
with
the annotation: @ORM\OneToMany(targetEntity=Contact::class, **mappedBy="societe"**). Hence the
**SublistConfig::new('societe', ...)**

> :warning: **Don't forget to declare your CrudConfigs in the construct**

Then, for each tab, declare a getEntityFields() method allowing you to list all the fields you want to see in the
sub-list.

```php
    public function getContactsFields(): array
    {
        $fonction = Field::new('fonction');
        $nom = Field::new('nom');
        $prenom = Field::new('prenom');
        $telephone = Field::new('telephone');
        $telephoneMobile = Field::new('telephoneMobile');
        $email = Field::new('email');
        return [
            $fonction,
            $nom,
            $prenom,
            $telephone,
            $telephoneMobile,
            $email,
        ];
    }
```

That's it!

## What the sublist shows

The sublist is the table of the list (lot 3.3.c): sort, totals (`getSublistTotalFields()` on the CRUD of the elements),
ruptures, actions of the rows (`setActions()`), cards on a phone, and a pager below it, without the choice of the rows
per page. There is no selection, no filter and no export.

- Its **title** (`<h3>`) is its own (`setTitle()`), else the label of its tab.
- The ids of its rows and cells are `sublist-<name>-<id>[-<field>-<label>]`, as in 1.x (`fieldsToUpdate`, see
  [crud.md](crud.md)).
- The sort and the pager keep the tab of the record (`?tab=<id>`).
- `withSortable()` (drag and drop of the rows) works as in the list.
- Empty, it says "No items.": give your own text with `setEmptyText('…')` (translated in the domain of the CRUD).

## A link to the list

`setListLink()` adds a link "Open in the list": the list of the CRUD of the elements, filtered on the record, on its
first page. It is shown only to a user who has the role `ROLE_<CRUD>_INDEX` of that CRUD.

```php
SublistConfig::new('client', $this->interventionCrudConfig)
    ->setFields($this->getInterventionFields())
    ->setListLink(),                      // the filter "client" of InterventionFilterSet
    // ->setListLink('customer', 'intervention.all') // another filter, another label
```

The filter is the `fieldname` of the sublist by default: an `EntityFilterType` of the filterset of that CRUD with that
id. Without such a filter, or with a filter of another type, the record is not shown: a `CruditException` says so (the
link would show every element). Add the filter, or give the id of another one.

## Sub-lists forms

You can add a form to your sub-list to add an element without leaving the record.
Simply add a FormConfig to your tab (tabs allow multiple elements, by passing an array) and configure it.

```php
"tab.champs" => [
    SublistConfig::new("categorie", $this->champCategorieCrudConfig)
        ->setActions($this->champCategorieCrudConfig->getItemActions())
        ->setFields($this->getChampFields()),
    FormConfig::new()
        ->setForm(ChampCategorieType::class)
        ->setDataSource($this->champCategorieCrudConfig->getDatasource())
        ->setSublist("categorie")
        ->setTitle('champ.add'),
]
```

You have to :

* set the form type with setForm()
* set the datasource that will create the new resource with setDataSource() (by default, the datasource of the CRUD of the record: give it when the
  element is of another CRUD)
* use setSublist()

In setSublist, you pass the ManyToOne property name that represents the main entity: the `fieldname` of the sublist
(e.g. for a sublists of comments, you could do `setSublist("post")`).

**The form goes under the sublist of the same tab** whose `fieldname` is that property (the first one, if several):

- it is behind the button "Add" of the sublist (`setAddLabel('…')` for another label), closed by default; the button
  opens it and gives the focus to its first field, "Cancel" or Escape closes it and gives the focus back to the button;
- its title (`setTitle()`) is the `<h4>` of its section, else the label of the button;
- sent with errors (422), it is shown open with its errors;
- once an element is added, the record comes back on its tab, the form open again for the next one
  (`?tab=<id>&crudit_add=<fieldname>`), the table and the counter of the tab up to date. `setSuccessRedirectPath()`
  is no longer needed for that; give it to go elsewhere (to your new entity:
  `$yourNewEntityCrudConfig->getPath(CrudConfigInterface::SHOW)`).

When the sublist is refused (its role, `setRole()`), its form is not built: not shown, and a POST is not handled.

A form of a sublist with no sublist of that property in its tab is rendered as before, as a brick of the tab.

Enable the controller `sublist` of `@2lenet/crudit-bundle` in your `assets/controllers.json`
(`"sublist": {"enabled": true, "fetch": "eager"}`; Flex does it): the page renders the form open, the controller
closes it. Without it, the form stays open under the sublist, as in 1.x (the button does nothing).

## A link to add an element

An element that has its own full form ("New intervention" on a client) is created on its own page: `setAddPath()`
puts a link in place of the button. A form of the tab wins over it.

```php
SublistConfig::new('client', $this->interventionCrudConfig)
    ->setFields($this->getInterventionFields())
    ->setAddPath($this->interventionCrudConfig->getPath(CrudConfigInterface::NEW), 'intervention.new'),
```

The link is shown only with the role of the path. For a path that depends on the record, give a function:
`->setAddPath(fn (Client $client): ?Path => Path::new('app_crudit_intervention_new', ['client' => $client->getId()]))`
(null: no link).

**The page is opened as it is.** The bundle does not link the new element to the record, and once saved it goes
where its CRUD sends it (`getAfterEditPath()`), not back to the record. To link it, pass the record in the path
(the function above) and read the parameter in your project, for example in `newInstance()` of the datasource of
the element or in its form type. Coming back to the record is up to the project.

## The counter of the tab

In a tab without a counter of its own (`Tab::setCount()`), the counter after the label is the number of elements of
its first sublist granted (its role), all pages. `Tab::setCount(null)` removes it. See [tabs.md](tabs.md#a-counter).
