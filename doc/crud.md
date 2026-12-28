To create a crud, simply type this command in the console of your project:

```php bin/console make:crudit```

You will then be asked a series of questions :

- the name of your Entity
- the namespace of your Controller
- if the command should also create filters related to your entity's fields

That's it! Several files have been created:

- ```src/Crudit/Config/EntityCrudConfig.php```
- ```src/Controller/Crudit/EntityController.php```
- ```src/Form/EntityType.php```
- ```src/Crudit/Datasource/Filterset/EntityFilterSet.php```
- ```src/Crudit/Datasource/EntityDatasource.php```

## How to sort your list:

```php
  public function getDefaultSort(): array
    {
        return [['numeroLot', 'ASC']];
    }
```

### Order of the first click on a column header

The first click on a date column sorts the most recent first; any other column sorts ascending. A column is a date when its type is `date`, `date_immutable`, `datetime`, `datetime_immutable`, `datetimetz`, `datetimetz_immutable`, `DateField` or `DateTimeField`, whether the type is set on the field or guessed from the Doctrine mapping. The type is only guessed when rows are displayed, so an empty list sorts ascending on the first click. Use `setFirstSortOrder()` to force the order of a column (`asc` or `desc`, any other value throws an `InvalidArgumentException`):

```php
Field::new('birthDate')->setFirstSortOrder(Field::SORT_ASC),  // oldest first
Field::new('amount')->setFirstSortOrder(Field::SORT_DESC),    // highest first
```

## How to change the default sorting of your autocomplete route

```php
public function getDefaultAutocompleteSort(): ?array
{
    return [['label', 'ASC']];
}
```

## How to configure the choices of the number of items to display:

```php
  public function getChoicesNbItems(): array
  {
      return [15, 30, 45, 60];
  }
  
  
```

## How to add actions:

It is possible to add actions to lists (the header of the list page), list items (the lines) and shows (the header
of the record). They are the buttons and menus of CruditUiBundle:

- **in the header**, the actions in their order; one of them is the **primary** one (`setPrimary()`: by default *Add*
  on the list, *Edit* on the record); `setDropdown(true)` puts an action in the menu "More actions", `setGroup()`
  under a heading of it; a `DropdownAction` is a button with its own menu; on a phone, only the primary action stays
  in the bar;
- **in a line**, the edition is an icon button, the other actions are in the menu of the line; `setDropdown(false)`
  shows one beside the edition, `setDropdown(true)` puts the edition in the menu.

```php
  public function getItemActions(): array
  {
      $res = parent::getItemActions();

      // Shown in the line, beside the edition
      $res['archive'] = ItemAction::new('action.archive', Path::new('app_client_archive'), Icon::new('archive'))
          ->setDropdown(false);

      return $res;
  }
```

```php
  public function getListActions(): array
  {
      $res = parent::getListActions();

      $res['import'] = ListAction::new('action.import.csv', Path::new('import_lot_melange'), Icon::new('upload'))
          ->setDropdown(true);

      $res['archive'] = ListAction::new('action.archive', Path::new('app_client_archive'), Icon::new('delete'))
          ->setDropdown(true)
          ->setGroup('group.maintenance')
          ->setVariant('danger')
          ->setConfirmModal(true);

      $res['reports'] = DropdownAction::new('action.reports', [
          'group.sales' => [ListAction::new('action.report_month', Path::new('app_report_month'))],
          [ListAction::new('action.report_custom', Path::new('app_report_custom'))],
      ], Icon::new('file'));

      $res['print'] = PrintAction::new();

      $res['batch'] = ListAction::new(
          'action.batch.bons_livraisons',
          Path::new('create_bons_livraisons'),
          Icon::new('fa7-solid:truck-loading')
      )->setIsBatch();

      return $res;
  }
```

- **Look**: `setVariant()` (`primary`, `secondary` by default, `ghost`, `warning`, `danger`, `danger-outline`, `link`:
  the variants of the `Button` of CruditUiBundle). `setCssClass()` adds classes of yours; the Bootstrap classes
  (`btn`, `btn-*`) have no effect.
- **Icons**: a logical name of CruditUiBundle (`add`, `edit`, `delete`, `back`, `download`, `upload`, `print`…) or an
  Iconify name (`fa7-solid:truck-loading`), locked by `ux:icons:lock`.
- **Confirmation**: `setConfirmModal(true)`. The question names the element ("Delete “Bob”?"); write your own with the
  key `modal.confirm.<label of the action>` of your domain, given `%entity%`.
- **Modal**: `setModal('client/_email_modal.html.twig')`, a template that extends
  `@LleCrudit/modal/_base_modal.html.twig` (blocks `header`, `body`, `footer`; variables `id`, `action`, `params`),
  with free content, with or without a form:

```twig
{% extends '@LleCrudit/modal/_base_modal.html.twig' %}

{% block header %}{{ 'client.email.title'|trans }}{% endblock %}
{% block body %}
    <form id="{{ id }}-form" method="post" action="{{ path(action.path.route, params) }}">
        <label for="{{ id }}-subject">{{ 'client.email.subject'|trans }}</label>
        <input id="{{ id }}-subject" name="subject" required autofocus>
    </form>
{% endblock %}
{% block footer %}
    <twig:LleCruditUi:Button commandfor="{{ id }}" command="close">{{ 'client.email.cancel'|trans }}</twig:LleCruditUi:Button>
    <twig:LleCruditUi:Button variant="primary" type="submit" form="{{ id }}-form">{{ 'client.email.send'|trans }}</twig:LleCruditUi:Button>
{% endblock %}
```

If you want to add a role for your action:

```php
  public function getListActions(): array
  {
      $res[] = ListAction::new('action.import.csv', Path::new('import_lot_melange'), Icon::new('upload'))
          ->setRole('ROLE_IMPORT')
          ->setDropdown(true);

      return $res;
  }
```

An action whose role is refused is hidden (`hide_if_disabled`, `true` by default), or shown disabled with the reason
"You do not have the rights for this action" (`setHideIfDisabled(false)` on the action, or `hide_if_disabled: false`).

The default way back (list, record, `LinksConfig::addBack()`) is labelled `action.back`: translate it in the
`messages` of your project, like `action.add`, `action.edit`…

Your own way back to the list (renamed, or built by hand) is marked with `setBack()`: it goes back by the history of
the navigation, without the id of the record, without checking a role.

## How to display the action under certain conditions

You can add conditions to actions, using the resource or not, in order to decide whether to display the action based on the data or the request.

To do this, simply use `setDisplayIf` (for the data) or `setDisplayIfByRequest` (for the request): the action is
hidden when it returns false.

```php
$actions[CrudConfigInterface::ACTION_SHOW] = ItemAction::new(
    'action.show',
    $this->getPath(CrudConfigInterface::SHOW),
    Icon::new('search')
)
    ->setRole(sprintf('ROLE_%s_%s', $this->getName(), CrudConfigInterface::SHOW))
    ->setDisplayIf(fn(Resource $resource) => $resource->isActive())
    ->setDisplayIfByRequest(fn(Request $request) => $request->query->has('actif'));
```

## How to disable an action, with its reason

When a rule of your data forbids an action, keep it shown and say why: the action is disabled (still focusable), its
reason is in a tooltip and read with it (in a menu, under its label).

- **Edition and deletion**: `canEdit()` / `canDelete()` on the entity return `true`, or the reason (a key of
  translation of your domain), or `false` (a generic reason).
- **Any action**: `setDisabledReason()`, a reason (a string is never called), or a closure given the resource of the
  line or of the record that returns the reason or null.

```php
// src/Entity/Client.php
public function canDelete(): bool|string
{
    return $this->active ? 'client.reason.active' : true;
}

// src/Crudit/Config/ClientCrudConfig.php
$actions['deactivate'] = ItemAction::new('action.deactivate', Path::new('app_client_deactivate'))
    ->setDisabledReason(fn (?Client $client): ?string => $client?->isActive() === false ? 'client.reason.inactive' : null);
```

You can configure editable conditions on ```lle\src\Dto\Field``` by adding
```php
 Field::new()->setEditInPlace(true)->setEditableIf(callback) 
```

### Edit in place

`Field::setEditable(?string $route = null, ?string $role = null)` (or `setEditInPlace(true)`) puts a pencil button beside
the value, in a list, a sublist or a record; a click opens a small editor under the value (Enter saves, Escape cancels).
Types: text, long text, e-mail, telephone, address, integer, decimal, amount, date, date and time, choice (one value),
entity (one element, with autocompletion) and boolean (a switch that saves on a change).

- The route is `edit_route`, else `app_crudit_<entity>_editdata`, else `app_<entity>_editdata`; the role is
  `ROLE_<CRUD>_EDIT` and `editRole` (checked with the element).
- The POST carries a CSRF token (`_token`, given to the cell by `crudit_eip()`); without a valid one,
  403 and nothing is saved. The POST checks the same rights as the editor (the field is declared editable in the list or
  the record of the CRUD, `setEditableIf()`, `editRole`) and takes one field per request. A field declared only in a sublist of another CRUD is accepted thanks to the
  signature (`_scope`: the element, the field, 12 hours) that its cell carries: `setEditableIf()` is then checked at
  the rendering only, and the options of the sublist (choices, format) are not known: text, number, date, boolean and
  entity only.
- The server validates (the constraints of the entity) and answers the field rendered again; on an error the editor
  stays open with the message and the page keeps the old value.
- The controller `inline-edit` must be enabled in `assets/controllers.json`, see `UPGRADE-2.0.md`.

## Write actions that will be executed in your crud

When we declare a new action in our page, we indicate the path of our method. This method must be in
```src/Controller/Crudit/EntityController.php```

## Configure the form to be displayed in the new and edit screens

In ```src/Form/EntityType.php```. The form is a basic Symfony form. Several formtypes are available.
See : [Form types](form_types.md), and [its layout](form_types.md#layout-of-a-form): sections (`GroupType`), the width of
a field (`span`), the number of columns (`getFormColumns()` of the CRUD, `lle_crudit.form_columns`).

![](img/form.png)

## Configure the filters in your list

In  ```src/Crudit/Datasource/Filterset/EntityFilterSet.php```. See [Filters](filter.md)

![](img/filter.png)

## Enable striped tables

To enable striped tables in the lists, you must add this scss :

```scss
.crudit-list {
    & > tbody > tr:nth-of-type(odd) {
        --#{$variable-prefix}table-accent-bg: var(--#{$variable-prefix}table-striped-bg);
        color: var(--#{$variable-prefix}table-striped-color);
    }
}
```

> :warning: **Don't forget to add your new crud to the menu in src/Crudit/CrudMenu/AppMenuProvider.php:**

```php
LinkElement::new(
    'menu.groupes',
    Path::new('app_crudit_contact_index'),
    Icon::new('/img/icons/contact.svg', Icon::TYPE_IMG),
    "ROLE_CONTACT_INDEX"
)
```

## How to add totals on your list:

It is possible to add totals to your list by adding the `getTotalsFields` method to the CrudConfig file.

```php
public function getTotalFields(): array
{
    return [
        'montantHt' => [
            'type' => CrudConfigInterface::SUM,
            'field' => Field::new('montantHt', 'currency'),
        ],
        'montantTtc' => [
            'type' => CrudConfigInterface::SUM,
            'field' => Field::new('montantTtc', 'currency'),
        ],
    ];
}
```

You can choose between 3 types of totals, `AVERAGE`, `SUM` and `COUNT`.
To use them, use the constants defined in the `CrudConfigInterface` file.

For computed totals that combine several columns, use `EXPRESSION` and provide a raw DQL expression:

```php
public function getTotalFields(): array
{
    return [
        'totalAmount' => [
            'type' => CrudConfigInterface::SUM,
            'field' => Field::new('totalAmount', 'currency'),
        ],
        'grossMargin' => [
            'type' => CrudConfigInterface::EXPRESSION,
            'expression' => 'SUM(root.totalAmount) - SUM(root.supplierCost)',
            'field' => Field::new('grossMargin', 'currency'),
        ],
    ];
}
```

`EXPRESSION` totals are also computed per group when `withSubtotals()` is used.

> :warning: **Don't forget to specify the type of your field, as Crudit is unable to determine this itself.**

You can also use totals on your sublist by adding `getSubListTotalFields` method to the CruditConfig file.
## How a field shows its value

Each type has its template, `@LleCrudit/field/<type>.html.twig`, rendered in a cell of the list, in a card (small
screens) and on the record. Its value is in a block `value`, inside `<span class="crudit-value crudit-value--<type>">`:
to change how a type looks, extend the template and override the block.

```twig
{# templates/crudit/field/amount.html.twig, given by Field::new('amount')->setTemplate(...) #}
{% extends '@LleCrudit/field/currency.html.twig' %}
{% block value %}{{ parent() }} <small>excl. tax</small>{% endblock %}
```

- An empty value (`null`, `''`, an empty collection or JSON) is a dash read as "Not set"
  (`@LleCrudit/field/_empty.html.twig`).
- The numbers (`integer`, `smallint`, `bigint`, `float`, `decimal`, `currency`) are aligned at the end of their column,
  the other types at its start: configuration `default_currency_alignment`, `default_integer_alignment`,
  `default_number_alignment` (`right`: at the end, `left` or `center`: at the start). One column: the option
  `alignment` of its field (`Field::new('code', null, ['alignment' => 'end'])`). A field of yours chooses with
  `getAlignment()` (`start`, `end`).
- In a cell of a list, the values are compact: a long text (textarea, Markdown, rich text, JSON) stays on two lines,
  a web address shows its host, a JSON is written on a line (`a, b`; `key: value, …`). The card and the record show
  them whole.
- Markdown and rich text (CKEditor) are always cleaned (the `sanitize` filter, `SanitizerInterface`); the headings of
  Markdown start at `h4`.
- A choice (`ChoiceField`) shows the translated label of its value (`choices`: label => value; domain
  `translationDomain`, `messages` by default). `tones` gives a tone by value, the label is then a status:

```php
Field::new('status', ChoiceField::class, [
    'choices' => ['status.prospect' => 'prospect', 'status.customer' => 'customer', 'status.lost' => 'lost'],
    'tones' => ['customer' => 'success', 'lost' => 'danger'],
]);
```

- A boolean: an icon and Yes or No, written; `reverseColors` puts Yes in the danger tone and No in the success one
  (when Yes is the bad news, as "Blocked"); `nullToFalse` shows No for `null` (else a dash).
- A web address: without its scheme (its host only in a cell), opened in a new tab (said to the screen readers); only
  `http(s)` makes a link.
- A collection (`DoctrineEntityField`): its number of elements.
- The progress: see [progressbar_field.md](progressbar_field.md).

## Configure route for DoctrineEntityField

To configure route for DoctrineEntityField, you must set the `route` options:

```php
Field::new('yourdoctrinentityfield', null, ['route' => 'your_route']);
```

Or:

```php
Field::new('yourdoctrinentityfield')->setOptions(['route' => 'your_route']);
```

## Configure autocomplete route for DoctrineEntityField

To configure autocomple route for DoctrineEntityField, you must set the `setAutocompleteUrl` method:

```php
Field::new('yourdoctrinentityfield')->setAutocompleteUrl('your_autocomplete_url');
```

If you want to be able to select several items, you need to add the `setMultiple` method:

```php
Field::new('yourdoctrinentityfield')->setAutocompleteUrl('your_autocomplete_url')->setMultiple(true);
```

## Configure role for DoctrineEntityField

If you want to add a role for your DoctrineEntityField:

```php
Field::new('yourdoctrinentityfield', null, ['route' => 'your_route', 'routeRole' => 'YOUR_ROLE']);
```

Or:

```php
Field::new('yourdoctrinentityfield')->setOptions(['route' => 'your_route', 'routeRole' => 'YOUR_ROLE']);
```

## How to refresh field on your list after using editInPlace:

It is possible to refresh the value of a field in a list/show/sublist after modifying one using the `fieldsToUpdate` method.
To do this, you need to return an array containing each id of the element you want to refresh and the HTML code contained in that element.

The id of the element contain a part call **'yourfieldlabel'**, if the label of your field start with 'field.' or 'label.', Crudit automatically remove it.
So if you've 'field.toto', 'yourefieldlabel' must be 'toto' but if you've 'text.toto' you'll have 'text.toto'.

```php
public function fieldsToUpdate(int|string $id): array
{
    $result = $this->em->getRepository(YourEntity::class)->find($id);

    if (!$result) {
        return [];
    }

    return [
        'sublist-yourentity-' . $result->getId() . '-yourfieldid-yourfieldlabel' => $this->twig->render('the/template.html.twig', [
            'view' => [
                'field' => Field::new('yourfield')->setEditable('app_crudit_your_entity_editdata')
            ],
            'resource' => $result,
            'value' => $result->getYourField(),
            'options' => [
                'decimals' => '2',
                'decimal_separator' => ',',
                'thousands_separator' => ' ',
            ],
        ]),
    ];
}
```

> Since 2.0 (edit in place, lot 3.4.b), the refreshed cells are highlighted for a moment, and a field rendered again
> with `setEditable()` is edited in place without more work: `eipToUpdate()` is no longer needed (it is ignored).

## Which fields can be edited in place

The `editdata` route only modifies the fields returned by `getEipFields()` of the crud config that owns the route.
For each submitted field, it also checks server side the rules the templates apply before displaying the edit in place:
the field `role`, its `editRole` (granted on the resource) and its `editableIf` callback.
Any other field is refused with a 403 response and a warning is logged, except a field of a sublist:
its cell carries a signed scope, for this element only, so it needs no declaration (see the limits in `UPGRADE-2.0.md`, "Edit in place").

By default, `getEipFields()` returns the fields set editable in place:
- in `getFields()`, for each key of `BASIC_FIELDS_KEYS` (`INDEX`, `SHOW`, `EDIT`, `NEW`, `DELETE`, `EXPORT`) and `ADDITIONAL_FIELDS_KEYS`,
- in the list and show bricks of this crud (tabs included) that display its own resources.

If your editable fields come from a custom `getFields()` key, add it to `ADDITIONAL_FIELDS_KEYS`:

```php
class YourEntityCrudConfig extends AbstractCrudConfig
{
    public const ADDITIONAL_FIELDS_KEYS = ['SUBLIST'];
}
```

If they are rendered elsewhere without `crudit_eip()` (custom template, custom JS...), or to give the server the options
of a sublist field (its choices, its format, `setEditableIf()`), declare them by overriding `getEipFields()` in the crud config that owns the `editdata` route:

```php
public function getEipFields(): array
{
    return array_merge(parent::getEipFields(), [
        Field::new('qte')->setEditable('app_crudit_yourentity_editdata', 'ROLE_YOURENTITY_QTE_EIP'),
    ]);
}
```

The fields are matched on the key sent by the edit in place (the field id, i.e. its name with `.` replaced by `_`, or its name).

While migrating an application, you can set `eip_strict: false` (see [Config](config.md)):
undeclared fields are then still saved, and a warning is logged for each of them.

## How to auto refresh the page:

It is possible to auto refresh the page for the list and/or the show using the `getListAutoRefresh`/`getShowAutoRefresh` methods.
To do this, you need to return an integer that corresponds to the time interval (in seconds) between 2 refreshes.

```php
public function getListAutoRefresh(): ?int
{
    return 60;
}

public function getShowAutoRefresh(): ?int
{
    return 60;
}
```

## The record (show brick)

Under the header of the page (title, status, subtitle, when it was created and modified), the record shows an alert,
the key information, then the fields: the label above the value.

**Sections.** Divide the fields into groups: each one is a section that folds (its title is a button in a `<h2>`).
The fields of no group make a card without title. The key of a group is the title of its section, translated in the
domain of the CRUD (`getTranslationDomain()`), else in `messages`; its id is `crudit-show-` and the key in ASCII
(`crudit-show-title-group1`).

```php
public function getFields(string $key): array
{
    switch ($key) {
        case CrudConfigInterface::SHOW:
            $fields = [
                'title.group1' => [
                    $field1,
                    $field2,
                    $field3,
                ],
                'title.group2' => [
                    $field4,
                    $field5,
                ],
            ];
            break;
    }
}
```

The first sections are open, the next ones folded, with `getShowNumberFieldGroupsOpened()` (all open by default). A
section whose fields are all refused to the user (their role) is not shown, but still counts here.

```php
public function getShowNumberFieldGroupsOpened(): ?int
{
    return 2;
}
```

**Columns.** A section has 4 fields per line by default, fewer when the room is short, 2 on a phone: change it for
the project (`lle_crudit.show_columns`, see [config.md](config.md)), for a CRUD (`getShowColumns()`) or for a
section (`getShowSectionColumns()`, by the key of the group). A field takes more columns with its option `span`
(`1`, `2`, `3` or `full`); a long text (textarea, Markdown, rich text, JSON) takes the whole line by itself. The
sections are in two columns on a wide screen (from 1280 px) as soon as there are 2, in one column otherwise; a
section takes the whole line, alone, with `getShowWideSections()` (by the key of the group).

```php
Field::new('address', null, ['span' => 2]);

public function getShowSectionColumns(): array
{
    return ['title.group2' => 2];
}

public function getShowWideSections(): array
{
    return ['title.history'];
}
```

**Status.** The first workflow field of the record (`WorkflowField`) is shown beside the title, with its transitions,
instead of in its section. To keep it in its section:

```php
public function isShowStatusInHeader(): bool
{
    return false;
}
```

**Subtitle, alert, key information.** None by default.

```php
public function getShowSubtitle(object $resource): ?string
{
    return $resource->getCustomer()?->getName();
}

// A text above the record, in a tone (info, warning, danger): getCssClass() of the element gives a colour only.
public function getShowAlert(object $resource): ?ShowAlert
{
    return $resource->isLate() ? ShowAlert::warning('alert.late', ['%count%' => $resource->getDelay()]) : null;
}

// A band of values under the header (a field can be both there and in a section)
public function getShowHighlights(): array
{
    return [Field::new('plannedOn'), Field::new('technician'), Field::new('amount', CurrencyField::class)];
}
```

The alert is a `Lle\CruditBundle\Dto\ShowAlert`; its message is a key of the translation domain of the CRUD, given
its parameters.

**Dates.** When the element has `getCreatedAt()`, `getCreatedBy()`, `getUpdatedAt()` or `getUpdatedBy()`, the header
says when it was created and modified, and by whom.

## The record that is its own form

For the users who edit everything, the record can be the form to edit it, with its tabs below: no step "read, then
Edit". It is set by CRUD (a project may have both kinds of record):

```php
public function getShowMode(): string
{
    return CrudConfigInterface::SHOW_MODE_FORM; // 'read' by default
}

// The sections of the form kept on the record, by the names of their GroupType in the form (a section managed in a
// tab is not shown twice); the fields before the first section are always kept. Null (the default): all of them.
public function getShowFormSections(): ?array
{
    return ['identity', 'planning', 'billing'];
}
```

The form is the one of the edit page (`getFormType(CrudConfigInterface::EDIT)`), with its validation and the summary
of its errors. The record keeps its header (without "Edit": Save is the primary action, in the bar of the form), its
alert and its key information: list there only what is not in the form (an amount computed, a progress), a value is
not repeated. Below the form, its tabs, which save on their own.

The bar of the form: its state ("No changes" / "Unsaved changes"), **Discard changes** (the record loaded again, its
values saved) and **Save** (the record shown again, with the message of success). Without changes, both are disabled;
**Ctrl+S** (⌘+S on a Mac) saves. Leaving with unsaved changes asks first, as the edit page.

**When the record is read anyway**, with the reason at its top:
- the user does not have the role `ROLE_<CRUD>_EDIT` for the element;
- "Edit" of `getShowActions()` is disabled for it: `canEdit()` of the element returns `false` or a reason, or
  `setDisabledReason()` (see [How to disable an action, with its reason](#how-to-disable-an-action-with-its-reason)).
  "Edit" hidden by `displayIf()` gives a record read, without reason.

**Status.** The status of the record (the first workflow field, as in the header of the record read) is the first
field of the form, in its first section (before the sections when fields come first), and no longer in the header. It
offers the current state and the states that the transitions lead to, those the user may apply (the role
`ROLE_<WORKFLOW>_WF_<TRANSITION>`); without any, it is read only. The role of the field (`setRole()`) applies in
the form too: without it, no status. The transition chosen is applied **with the save**, in one go:
- **the guards are evaluated on the values typed**: as the user changes a field, the page asks the server which
  statuses those values allow (nothing is saved) and offers those only, with the CSRF token of the form (a stateless
  token, `stateless_token_ids`, is double-submitted as the recipe of Symfony does it). A guard that needs a technician
  offers "Planned" once the technician is typed;
- a status chosen that the values no longer allow goes back to the status saved, with a warning in a toast, and
  the reason the guard gives (a `TransitionBlocker` added by a listener: its message is a translation key or a text;
  the expression of `guard:` gives none);
- on the save, the transition is checked again (role and guards, on the element as typed): refused, it is an error of
  the field and nothing is saved. Allowed, it is applied once the form is valid, just before the save, as the route of
  the transitions does: its events (`entered`, `completed`…) are sent even if the save then fails (a choice: the
  transition is not applied twice, nor undone);
- the constraints of the element are validated **before** the transition, on the state saved: a rule that depends on
  the state the transition leads to ("closedAt required once Done") is a guard of that transition, which gives its
  reason to the user, not a constraint;
- a transition `danger` (metadata of the workflow) is confirmed before the save, as in the menu of the status;
- a status that locks the record (Done, Cancelled…) shows it read after the save.

```php
#[AsEventListener(event: 'workflow.intervention.guard.plan')]
public function __invoke(GuardEvent $event): void
{
    if ($event->getSubject()->getTechnician() === null) {
        $event->addTransitionBlocker(new TransitionBlocker('intervention.guard.technician', 'technician'));
    }
}
```

To give the statuses, the page fills the element with the values typed, without saving it, then loads it again
from the database (`refresh()`, when Doctrine manages it), with the elements the form changed (the lines of a
collection, the element of a subform); a new element typed is not saved: a flush later in that request saves nothing
typed. Only what the preview changed is loaded again: an element changed before it in the request (the last activity
of the user…) keeps its change. A guard must still not flush (the values typed would be saved).

The status is in the form when its form of the record has it (a `FormConfig` with `isRecord()`, the field of the
status and its role): else it stays in the header of the record.

With `isShowStatusInHeader()` returning `false`, the status is not in the form either: change it in its own section
of the record read, or in the form of the project.

The form sent to a record locked meanwhile (a colleague changed its status) is refused: nothing is saved, the record is
shown read, with "Your changes have not been saved" (an answer `409 Conflict`). The page says it as soon as the user
changes a field after the record was locked.

**Validation.** The sections left out by `getShowFormSections()` are not in the form, but the entity is validated as a
whole: a constraint that fails on a field of a section left out (a `NotBlank` on a value empty in the database) prevents
saving, with its error at the top of the form, and no field to correct on the record. Keep on the record the sections
whose fields have constraints, or give them validation groups.

**Edit** in the list and the sublists leads to the record; `/edit/{id}` stays valid.

The page is `CrudConfigInterface::SHOW_FORM` in `getBrickConfigs()` (`getShowFormBricks()`: `LinksConfig`, a
`ShowConfig` without fields for the alert and the key information, the `FormConfig` with `setRecord(true)`, then the
tabs). The forms of the tabs must not have the name of the form of the record (the block prefix of their type),
whatever their order.

## How to group rows in your list (rupture)

It is possible to visually group list rows by a field value using `setRuptGroup`. Two levels are supported.

```php
public function getFields(string $key): array
{
    switch ($key) {
        case CrudConfigInterface::INDEX:
            $fields = [
                Field::new('groupField')->setRuptGroup(1),
                Field::new('subGroupField')->setRuptGroup(2),
                Field::new('fieldA'),
                Field::new('fieldB'),
            ];
            break;
    }
}
```

Any sort configured on the list (user click or `getDefaultSort`) takes priority over the rupture sort by default. The rupture sort is appended after the existing sorts to guarantee consistent visual grouping within pages. See `withRuptSortPriority()` below if you need the rupture to always be the primary sort.

A group header row is always displayed, even when a group continues from the previous page.

> :warning: **Rupture fields must be database-mapped properties or Doctrine relations. Computed PHP methods are not supported.**

## How to group rows by a date part (year, month, day…)

When the rupture field is a date, use `setRuptDateFormat` to define the grouping granularity. This method accepts a PHP date format string and is used for SQL `GROUP BY` computation and for comparing successive rows to detect group changes.

```php
Field::new('yourDateField')->setRuptGroup(1)->setRuptDateFormat('Y-m'),  // group by month
Field::new('yourDateField')->setRuptGroup(1)->setRuptDateFormat('Y'),    // group by year
Field::new('yourDateField')->setRuptGroup(1)->setRuptDateFormat('Y-m-d'),// group by day
```

Supported format characters: `Y`, `y`, `m`, `n`, `d`, `j`, `H`, `h`, `i`, `s`. Literal separators (`-`, `/`, ` `, `:`) are passed through as-is.

> :warning: The grouping uses the DQL function `DATE_FORMAT` (MySQL, MariaDB), which Doctrine does not provide: without
> it, the list fails with "Expected known function, got 'DATE_FORMAT'". Declare it in your project, for instance with
> `beberlei/doctrineextensions`:
>
> ```yaml
> # config/packages/doctrine.yaml
> doctrine:
>     orm:
>         dql:
>             string_functions:
>                 DATE_FORMAT: DoctrineExtensions\Query\Mysql\DateFormat
> ```

To control how the date appears in the rupture header row, use `setRuptDateDisplayFormat`. It also accepts a PHP date format string and is applied only to the header label — it has no effect on SQL grouping or data cells.

```php
Field::new('yourDateField')
    ->setRuptGroup(1)
    ->setRuptDateFormat('Y-m')           // group by month (SQL + row comparison)
    ->setRuptDateDisplayFormat('m/Y'),   // display as "06/2026" in the header
```

> :warning: **If `setRuptDateDisplayFormat` is not set, the header falls back to the field's normal rendered value.**

## How to customise the rupture header row

### CSS class

Use `setRuptCssClass` to apply Bootstrap (or custom) CSS classes to the rupture header `<tr>`. The default is no extra class.

```php
Field::new('groupField')->setRuptGroup(1)->setRuptCssClass('bg-info text-center'),
```

### Show the field as a regular column too

By default the rupture field is hidden from the data rows (it only appears as a group header). Use `setRuptHideFromList(false)` to keep it visible as a normal column as well.

```php
Field::new('groupField')->setRuptGroup(1)->setRuptHideFromList(false),
```

### Label for null values

When the field value is `null`, the header displays `"{field label} empty"` using the translation key `crudit.rupture.null_label`. Override this with `setRuptNullLabel`:

```php
Field::new('groupField')->setRuptGroup(1)->setRuptNullLabel('my.custom.translation.key'),
```

## How to give the rupture sort priority over other sorts

By default, user-defined sorts (column clicks, `getDefaultSort`) take precedence and the rupture sort is appended after them. Use `withRuptSortPriority()` on the rupture field to invert this: the rupture becomes the primary sort and existing sorts apply within each group.

```php
Field::new('orderDate')
    ->setRuptGroup(1)
    ->setRuptDateFormat('Y-m')
    ->withRuptSortPriority(),   // rupture is always the first ORDER BY
```

Without this option the rupture sort is appended last, so clicking a column header re-orders within the current groups but the groups themselves may not remain contiguous if the column sort conflicts with the rupture field.

## How to add subtotals per rupture group

When `getTotalFields` is defined, you can also display subtotals for each level-1 rupture group by adding `withSubtotals()` to the rupture field.

```php
Field::new('groupField')->setRuptGroup(1)->withSubtotals(),
```

The subtotals use the same fields defined in `getTotalFields`. They are computed via a single SQL `GROUP BY` query and are therefore accurate across all pages, not just the visible page.

A subtotal row is displayed at the end of each group. If a group spans multiple pages, the same global subtotal is repeated on each page.

> :warning: **`withSubtotals()` only works on level-1 rupture fields. Level-2 rupture groups do not have subtotals.**

> :warning: **The datasource must extend `AbstractDoctrineDatasource` for subtotals to be available.**

### Complete example

```php
Field::new('orderDate')
    ->setRuptGroup(1)
    ->setRuptDateFormat('Y-m')
    ->setRuptDateDisplayFormat('m/Y')
    ->setRuptHideFromList(false)
    ->setRuptCssClass('bg-info text-center')
    ->setRuptNullLabel('my.custom.null_key')   // optional
    ->withRuptSortPriority()                   // optional — rupture sorts before any other sort
    ->withSubtotals(),
```

## How to enable drag-to-sort on a list

Crudit provides a built-in drag-and-drop reordering feature for list bricks, powered by [SortableJS](https://sortablejs.com). When enabled, a drag handle appears as the first column of the table. Dropping a row sends the new order to the server and persists it immediately.

### 1. Add a position field to your entity

Your entity must expose a field (typically `position`) with a getter and a setter:

```php
#[ORM\Column(type: 'integer', nullable: true)]
private ?int $position = null;

public function getPosition(): ?int
{
    return $this->position;
}

public function setPosition(?int $position): void
{
    $this->position = $position;
}
```

Don't forget to generate and run the corresponding Doctrine migration.

> :warning: **Do not add a unique constraint on the position field.** During a reorder operation, positions are updated one row at a time, which means two rows may temporarily share the same value. A unique constraint would cause a database error mid-save.

### 2. Enable sortable in the CrudConfig

Override `getSortableField()` in your `CrudConfig` to return the name of the position field:

```php
public function getSortableField(): string
{
    return 'position';
}
```

That's all that is required. The `/sort` route is automatically exposed by `TraitCrudController`, and the drag handle column is rendered automatically in the list template.

### 3. Sort the list by position by default (required)

Override `getDefaultSort()` in your `CrudConfig` so rows always appear in the saved order:

```php
public function getDefaultSort(): array
{
    return [['position', 'ASC']];
}
```

> :warning: **The drag handle is only displayed when the list is currently sorted by the sortable field in ascending order (ASC) as the primary sort. If the user sorts by another column, or sorts by the position field in descending order, the handle disappears automatically. This is a safety measure: saving a descending order would persist positions in reverse, and saving after sorting by another field would produce an incoherent order.**

### 4. Customize the sort URL (optional)

By default the sort endpoint is `/{your-crud-prefix}/sort`. If you need to point to a different route, override `getSortableUrl()` in your `CrudConfig`:

```php
use Lle\CruditBundle\Dto\Path;

public function getSortableUrl(): Path
{
    return Path::new('app_custom_sort_route');
}
```

> :warning: **The sort action checks the `ROLE_{NAME}_EDIT` permission. Make sure this role is granted to users who should be allowed to reorder items.**

> :warning: **Drag-to-sort is not compatible with active filters or multi-page pagination: the saved position reflects the visual order of the current page only. It is recommended to disable filters and set a high enough page size when using this feature.**

### Using drag-to-sort on a sublist

The sortable feature also works on sublist bricks. It requires two things:

1. `getSortableField()` configured on the child `CrudConfig` (same as for a standalone list)
2. `withSortable()` called explicitly on the `SublistConfig`

The `SublistConfig` then reads the sort field and the sort URL automatically from the child `CrudConfig`.

```php
// ParentCrudConfig.php
SublistConfig::new('parent', $childCrudConfig)
    ->setFields($this->getFields(CrudConfigInterface::SHOW))
    ->setActions($this->getItemActions())
    ->withSortable(),
```

```php
// ChildCrudConfig.php
public function getSortableField(): string
{
    return 'position';
}
```

> :warning: **Drag-to-sort on a sublist is only meaningful when the position field is scoped to the parent entity — i.e. each parent owns its own ordered set of children. If the position is global across all parents, reordering from one parent's sublist would corrupt the order of the others.**

Example of a correct setup: a `Section` entity has a `position` field and belongs to a `Page`. Each `Page` has its own sections in its own order. Reordering sections from one page's sublist has no effect on another page's sections.
