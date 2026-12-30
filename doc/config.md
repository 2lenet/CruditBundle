# Config

We have several configurations available to manage different functionalities.

**1. CRUD**

We have three configurations for managing the alignment of numbers with three possible values: left, center and right:
- `default_currency_alignment`
- `default_integer_alignment`
- `default_number_alignment`

The forms are on a grid: `form_columns` is the most fields on a line (1 to 4, 4 by default), fewer when the room
is short, one on a phone. A CRUD changes it with `getFormColumns()`, a form with `FormConfig::setColumns()`, a section
with the option `columns` of its `GroupType`; a field takes 2 or 3 columns or the whole line with its option `span` (see
[Form types](form_types.md#layout-of-a-form)).

```yaml
lle_crudit:
    form_columns: 3
```

The record: `show_columns` is the number of fields per line in a section of a record, 1 to 4 (`4` by default); a field takes
more with its option `span` (see [crud.md](crud.md#the-record-show-brick)).

```yaml
lle_crudit:
    show_columns: 3
```

Every brick of a tab has a role: the one set with `setRole()`, or a generated one
(`ROLE_<CRUD>_<BRICK TYPE>_<TAB>`, see [Tabs](tabs.md#default-roles)). A tab is displayed when one of its bricks is.
The role of a brick is checked before the brick is built:
a brick whose role is not granted is not built, so its form is not handled nor saved.

**Behavior change (1.24.0):** the `generate_default_role` option is removed, the roles are always generated.
Delete it from your configuration, see the [upgrade guide](../UPGRADE-1.24.md).

`eip_strict` (default: `true`) makes the `editdata` route refuse the fields that are not declared editable in place
in the crud config (see [Which fields can be edited in place](crud.md#which-fields-can-be-edited-in-place)).
Set it to `false` only temporarily while migrating an application: the undeclared fields are then saved,
and a warning is logged for each of them.

```yaml
lle_crudit:
    eip_strict: false
```

**2. Actions**

Two configurations decide whether an action whose role is refused is hidden or shown disabled, with the reason
"You do not have the rights for this action":
- `hide_if_disabled`: `true` (hidden) by default;
- `delete_hide_if_disabled`: the same for the deletions, `null` by default (as `hide_if_disabled`).

`setHideIfDisabled()` on an action wins over them. An action disabled by a rule of your data (`canEdit()`,
`canDelete()`, `setDisabledReason()`) is always shown, with its reason; an action whose `setDisplayIf()` returns
false is always hidden (see [crud.md](crud.md)).

**3. Others**

These configurations manage the features in your application header.

`add_connect_profile_link` adds a link to your profile page (`<connect_url>profile`) in the user menu of the header.

You must have a `connect_url` variable in your `twig.yaml` file like this:

```yaml
twig:
    globals:
        connect_url: '%env(CONNECT_URL)%'
```

During an impersonation (`switch_user`), a banner above the header always says whose account is used and gives the
way back, "Back to my account" (no option: `add_exit_impersonation_button` is removed in 2.0, see UPGRADE-2.0.md,
"The header").

`exit_impersonation_path` is the route to which "Back to my account" leads after exiting the impersonation (default:
`homepage`).

`ignore_referer_routes` allow you to configure routes that will not be saved in the user's navigation session.

The value is an array of regexes matching the routes

```yaml
ignore_referer_routes:
    - /\/admin\/[0-9]+/
    - /\/login
```

Only the pages of the application's own host (the scheme and port are not compared) are kept in the navigation session:
they are the targets of the redirections (after a form, a delete, a workflow transition) and of the "Cancel"
and "Back" buttons.

#### Behavior change (1.24.0)

- A link from another site (a subdomain included) is no longer kept as the page to go back to:
  after a form, "Cancel" and "Back", the user goes to the list. The entries of another host already in session are ignored.
- The navigation stack is no longer updated on sub-requests, nor on a request without session cookie
  (for example the first page after a "remember me" login): the page to go back to is then the list.
- Behind a reverse proxy, the host must be the one of the browser: if the proxy does not forward the `Host` header,
  every page is rejected and "Back"/"Cancel" always go to the list. The scheme and port are not compared.
