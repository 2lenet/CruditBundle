# Config

We have several configurations available to manage different functionalities.

**1. CRUD**

We have three configurations for managing the alignment of numbers with three possible values: left, center and right:
- `default_currency_alignment`
- `default_integer_alignment`
- `default_number_alignment`

We have four configurations for columns/card display :
- `css_class_columns_form` — CSS class applied to each field column in form view
- `css_class_columns_show` — CSS class applied to each field column in show view
- `css_class_columns_card` — CSS class applied to each field column in card view
- `number_cards_per_row` — number of cards displayed per row

```yaml
lle_crudit:
    css_class_columns_form: 'col-sm-12 col-md-6'
    css_class_columns_show: 'col-sm-12 col-md-6'
    css_class_columns_card: 'col-sm-12 col-md-4'
    number_cards_per_row: 3
```

If you want to have roles on all your bricks (sublist, form, template, etc.), you can add the following configuration:
- `generate_default_role`

The role of a brick (`setRole()`, or the generated one) is checked before the brick is built:
a brick whose role is not granted is not built, so its form is not handled nor saved.

**Behavior change (1.23.0):** with `generate_default_role`, every brick of a tab gets a generated role
(`ROLE_<NAME>_<BRICK TYPE>_<TAB>`, for example `ROLE_BOOK_SHOW_INFOS` for a show brick in the `tab.infos` tab), and this role is now checked for every type of brick (show, list, links, tag, controller...),
not only for the form, sublist, history and template bricks. Grant these roles to the users who must keep seeing these bricks
(see [Tabs](tabs.md)).

`eip_strict` (default: `true`) makes the `editdata` route refuse the fields that are not declared editable in place
in the crud config (see [Which fields can be edited in place](crud.md#which-fields-can-be-edited-in-place)).
Set it to `false` only temporarily while migrating an application: the undeclared fields are then saved,
and a warning is logged for each of them.

```yaml
lle_crudit:
    eip_strict: false
```

**2. Actions**

There are two different configurations for managing the display of actions (possible values: true/false):
- `hide_if_disabled`
- `delete_hide_if_disabled`

**3. Others**

These configurations manage the features in your application header.

`add_connect_profile_link` add a button to access your profile page.

You must have a `connect_url` variable in your `twig.yaml` file like this:

```yaml
twig:
    globals:
        connect_url: '%env(CONNECT_URL)%'
```

![](img/profile_link_button.png)

`add_exit_impersonation_button` add a button to the header if you are impersonating someone.

`exit_impersonation_path` manages the url to which you will be redirected after exiting impersonation (default: `homepage`).

![](img/exit_impersonation_button.png)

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

#### Behavior change (1.23.0)

- A link from another site (a subdomain included) is no longer kept as the page to go back to:
  after a form, "Cancel" and "Back", the user goes to the list. The entries of another host already in session are ignored.
- The navigation stack is no longer updated on sub-requests, nor on a request without session cookie
  (for example the first page after a "remember me" login): the page to go back to is then the list.
- Behind a reverse proxy, the host must be the one of the browser: if the proxy does not forward the `Host` header,
  every page is rejected and "Back"/"Cancel" always go to the list. The scheme and port are not compared.
