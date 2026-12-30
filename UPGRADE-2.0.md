# Upgrade from 1.x to 2.0

> **Work in progress.** This guide is filled in lot by lot while `feature/redesign` moves forward
> (see the migration plan in the `crudit-v2` mockup repository, `doc/plan-migration.md`).
> Each section says which lot completes it. Entries marked *draft* come from the inventory of the
> 26 projects using Crudit (`doc/inventaire-points-extension.md` in `crudit-v2`) and are not final.

Crudit 2.0 is a **breaking** release: new design, no more Bootstrap, no more Webpack in the bundle.
There is no compatibility layer between the old and the new theme.

**Crudit 2.0 and DashboardBundle 3.0 are released together.** The 2.x dashboard templates use
Bootstrap classes that Crudit 1.x used to provide: upgrade both, or load Bootstrap yourself.

## Checklist

1. [Install CruditUiBundle and Stimulus](#1-requirements-and-installation) *(lot 1.1)*
   - [Convert the icons to Iconify names and run `ux:icons:lock`](#icons) *(lot 1.3)*
2. [Change the layout you extend](#2-layout) *(lot 2.1)*
   - [Update your menu providers: icons, badges](#the-items-of-the-menu-lot-21a) *(lot 2.1.a)*
   - [Configure your logo, favicon and footer](#logo-and-footer-lot-21c) *(lot 2.1.c)*
   - [Log out in POST, give the user menu its name, role and email](#the-header-lot-22a) *(lot 2.2.a)*
   - [Check the header of your CRUD pages: one `<h1>`, the breadcrumb](#title-of-the-page-and-breadcrumb-lot-22b) *(lot 2.2.b)*
   - [Import the route of the global search and list its entities](#global-search-lot-22c) *(lot 2.2.c)*
3. [Replace the SCSS theme by CSS variables](#3-theme-scss-variables-to-css-variables) *(lot 1.2)*
4. [Decide what to do about Bootstrap](#4-bootstrap) *(lot 1.2)*
5. [Fix `setCssClass()` on actions: `setVariant()`, `setPrimary()`, the reasons](#5-actions) *(lot 3.1.a)*
6. [Review your `lle_crudit` configuration](#6-configuration) *(lots 2.1, 3.2, 3.3.a)*
7. [Review your template overrides](#7-template-overrides) *(each lot)*
   - [Declare a tone per state of your workflows, replace your links to the transitions](#workflows-lot-34c) *(lot 3.4.c)*
   - [Batch actions: the selection bar, `ids` and `all_page`, the free modals](#batch-actions-lot-31c) *(lot 3.1.c)*
   - [Filters: the bar and the panel, `setPrimary()`, your filter templates, the controllers to enable](#filters-lot-31e) *(lot 3.1.e)*
   - [Saved filters: a table to create, a route to import, the controller `saved-filters`](#saved-filters-lot-31f) *(lot 3.1.f)*
   - [The pager: one, below the table; the controller `pager`; `_pager.html.twig` and `items-per-page` gone](#the-pager-lot-31d) *(lot 3.1.d)*
   - [Check your field templates: block `value`, no Bootstrap, `barCssClass` and `tableCssClass` removed](#7-template-overrides) *(lot 3.4.a)*
   - [The record: `number_cards_per_row` removed, `span` instead of the classes of Bootstrap (removed options seen only when the page is shown), the status and the dates in the header, `getShowAlert()`, `getShowNumberFieldGroupsOpened()` counts the groups only](#the-record-lot-33a) *(lot 3.3.a)*
   - [The tabs of a record: the component Tabs, the tab in the address (`?tab=`, no more `#id`), roles checked by the server, a counter, a form back to its tab](#the-tabs-of-a-record-lot-33b) *(lot 3.3.b)*
   - [The sublist of a record: the table of the list, ids `sublist-`, the form of the tab under its button "Add" and open again after an add, `setAddPath()`, `setListLink()`, the tab counts its elements, the controller `sublist` to enable](#the-sublist-of-a-record-lot-33c) *(lot 3.3.c)*
   - [The history of a record: a timeline with "before → after", the creation as an entry, the controller `timeline` to enable, `data` of an entry replaced by `changes`](#the-history-of-a-record-lot-33d) *(lot 3.3.d)*
   - [The tags of a record: toggle buttons, the route in POST with the token `crudit_tag` and the state `active`, the tags of the record only without the role, the controller `tags` to enable](#the-tags-of-a-record-lot-33e) *(lot 3.3.e)*
   - [The record that is its own form: new and optional (`getShowMode()`), two methods more on `CrudConfigInterface`, the page `SHOW_FORM`, "Edit" leads to the record](#the-record-that-is-its-own-form-lot-33g) *(lot 3.3.g)*
   - [Edit in place: a button and a panel, the controller `inline-edit` to enable, `crudit-eip-*` renamed, `eipToUpdate()` no longer needed](#edit-in-place-lot-34b) *(lot 3.4.b)*
   - [The rich text editor: `RichTextType` replaces `CKEditorType`, FOSCKEditorBundle removed, the sanitizer is HtmlSanitizer, the controller `rich-text` to enable](#the-rich-text-editor-lot-32e) *(lot 3.2.e)*
   - [The Markdown editor: `MarkdownType` has a toolbar and a preview from the server, EasyMDE removed, the route and the controller `markdown-editor` to enable](#the-markdown-editor-lot-32e) *(lot 3.2.e)*
   - [Forms: the theme of Crudit is imposed, widths by `span`, columns by `form_columns`, a form with errors is answered by a 422](#forms-lot-32a) *(lot 3.2.a)*; lists with search instead of Tom Select, `disable_tom_select` removed, collections (`sortable`, `entry_label`) and files of Vich, the translated field in tabs and the cron expression checked by the server, the controllers `combobox`, `collection`, `file-drop`, `translatable` and `cron` to enable *(lot 3.2.c)*
   - [Security: `delete` in POST with a token, default roles to grant, `canEdit()`, the access to `autocomplete`, the size of the exports](#security-of-the-routes-crudit699) *(crudit#699)*
8. [Review your JavaScript](#8-javascript) *(lots 1.1, 3.2)*
9. [Check the other 2LE bundles you use](#9-other-bundles) *(lot 5.8)*
10. [Languages, dates and numbers](#10-languages-dates-and-numbers) *(lot 1.4)*

## 1. Requirements and installation

*Draft, completed by lot 1.1.*

- New dependency: `2lenet/crudit-ui-bundle` (installed automatically, design system shared with DashboardBundle).
- `symfony/stimulus-bundle` and `symfony/ux-twig-component` are required. If your project had no
  Stimulus before, Flex does not create the configuration: `assets/controllers.json`,
  `assets/bootstrap.js` (`startStimulusApp`) and, under Encore, `enableStimulusBridge()` in
  `webpack.config.js`. The Flex recipe of CruditUiBundle does it for you.
- The `intl` extension of PHP is required (by CruditUiBundle, lot 1.4): dates and numbers follow the
  locale, see [§10](#10-languages-dates-and-numbers).
- Works with **Webpack Encore** and **AssetMapper**. A project with a Vue front stays on Encore.
- Remove `vendor/2lenet/crudit-bundle/assets/sb-admin/...` imports (SCSS and JS).
- **Crudit is a Symfony UX package too** (`@2lenet/crudit-bundle`, keyword `symfony-ux`): its Stimulus controllers
  (`2lenet--crudit-bundle--confirm`, `2lenet--crudit-bundle--back-to-top`, more in the next lots) and `crudit.css`,
  the styles of the layout and of the CRUD screens. *(lot 2.1.0)*
  - **AssetMapper**: the bundle registers its `assets/dist` folder; Flex adds the controllers to
    `assets/controllers.json`.
  - **Webpack Encore**: add the package to your `package.json`, then `npm install`:

    ```json
    "@2lenet/crudit-bundle": "file:vendor/2lenet/crudit-bundle/assets"
    ```

    and enable its controllers in `assets/controllers.json` (Flex does it when it knows the package):

    ```json
    "@2lenet/crudit-bundle": {
        "back-to-top": {"enabled": true, "fetch": "eager"},
        "confirm": {"enabled": true, "fetch": "eager"}
    }
    ```

### Icons

*Lot 1.3. How a `CrudConfig` passes an icon (`Icon::new()`) is completed by the screen lots.*

- **No more icon font**: once lot 2.1 is merged, CruditBundle no longer loads Font Awesome (the `sb-admin` assets that
  load it go with the former layout; until then, the templates of `feature/redesign` still use Font Awesome classes).
  The icons are SVG rendered by Symfony UX Icons (`symfony/ux-icons` **3.5 or later**, required by CruditUiBundle for
  its finder), in the library chosen by the project (`lle_crudit_ui.icons.library`, Font Awesome 7 by default), see
  the [installation](https://github.com/2lenet/CruditUiBundle/blob/main/docs/installation.md#icons) and the [configuration](https://github.com/2lenet/CruditUiBundle/blob/main/docs/configuration.md#icons) of
  CruditUiBundle.
- **No Font Awesome CSS classes are understood (4, 5 or 6)**: `fa fa-truck`, `fas fa-truck`, `far fa-clock`,
  `fa-solid fa-truck` or `fab fa-github`. The icons of the project (actions, menu, tabs) become **Iconify names**:
  `fas fa-truck` and `fa-solid fa-truck` give `fa7-solid:truck`, `far fa-clock` gives `fa7-regular:clock`, and the
  brands (`fab fa-github`, menus and social links) give `fa7-brands:github`. Many names changed since Font Awesome 4
  and 5 (`fa-trash-o` is `fa7-regular:trash-can`; `fa-edit` is `fa7-regular:pen-to-square` from Font Awesome 4, an
  alias of the outlined `pencil-square-o`, and `fa7-solid:pen-to-square` from `fas fa-edit` in Font Awesome 5): check
  each one on [ux.symfony.com/icons](https://ux.symfony.com/icons). Any icon set of Iconify can be used
  (`lucide:truck`).
- **Before committing**, run `bin/console ux:icons:lock` and commit `assets/icons/`: production reads the icons from
  it, without calling Iconify. Remove `auto_lock`, which the recipe of Symfony UX Icons enables in development: it
  only copies the icons displayed while developing, so an icon never displayed would be missing in production.
  The icons the project builds in PHP or stores in the database need a finder of the project
  (`Symfony\UX\Icons\IconFinderInterface`), see the [installation of CruditUiBundle](https://github.com/2lenet/CruditUiBundle/blob/main/docs/installation.md#icons).
- **After changing the library** (`lle_crudit_ui.icons.library`), delete the folders of the Iconify prefixes of the
  former library (`assets/icons/fa7-solid/` and `assets/icons/fa7-regular/` for Font Awesome, `assets/icons/lucide/`
  for Lucide) and run `bin/console ux:icons:lock` again: the command deletes nothing, and the icons of the former
  library would stay in the repository.
- A project that keeps the Font Awesome classes stays on CruditBundle 1.x.

## 2. Layout

*Draft, completed by lot 2.1.*

The layout lost its `sb_admin` folder. In every template extending it:

```twig
{# before #}
{% extends '@LleCrudit/layout/sb_admin/layout.html.twig' %}
{# after #}
{% extends '@LleCrudit/layout/base.html.twig' %}
```

The blocks you most likely override keep their name and role: `stylesheets`, `javascripts`,
`page_title`, `favicon`, `brand`, `header`, `header_right`, `header_nav`, `menu`, `body`, `content`,
`footer`, `side_footer`, `main`. Also kept: `autorefresh`, `head_stylesheets`, `head_javascript`,
`body_javascript`, `modal_confirmation`, `scroll_top`, `logo`. *(lot 2.1.0)*

The blocks `logo`, `side_header`, `side_footer`, `header_nav` and `header_right` are in
`layout/base.html.twig` itself (in 1.x they were in included templates, where a template extending the layout could
not override them): you can now override any block of the layout, whatever the template that holds its content.

**The layout loads neither CSS nor JavaScript any more** (`bundles/llecrudit/sbadmin/app.css` and `app.js` are
gone): the blocks `stylesheets` and `javascripts` are empty. Load the CSS of CruditUiBundle, then the one of Crudit,
then yours, and your Stimulus application:

```twig
{# AssetMapper #}
{% block stylesheets %}
    <link rel="stylesheet" href="{{ asset('@2lenet/crudit-ui-bundle/ui.css') }}">
    <link rel="stylesheet" href="{{ asset('@2lenet/crudit-bundle/crudit.css') }}">
{% endblock %}
{% block javascripts %}{{ importmap('app') }}{% endblock %}
```

```js
// Webpack Encore, in your entry point (assets/app.js)
import '@2lenet/crudit-ui-bundle/dist/ui.css';
import '@2lenet/crudit-bundle/dist/crudit.css';
import './bootstrap.js';
```

`{{ parent() }}` in these blocks now adds nothing. The two scripts of FOSJsRouting are still in `<head>` *(to be
reviewed)*.

New markup, if you rewrite the block `body`: `<div id="crudit-sidebar" role="complementary">` (logo, filter, then
`<nav id="main-nav">` with the menu, then the button that reduces it; the logo is `<a class="crudit-brand">`, with
`crudit-brand__full`, `__logo`, `__name` and `__mark` for the rail), then `<div class="crudit-shell__body">` with `<header>`, `<main id="main"
tabindex="-1">` and the footer. **Keep the ids `main` and `main-nav`**: the skip links go there. Without Bootstrap,
the old markup of SB Admin (`#wrapper`, `#content-wrapper`, `container-fluid`) is not styled any more: the simplest
is to stop overriding `body`, and to keep only the blocks inside it (`brand`, `menu`, `header`, `footer`, `content`).

Out of the block `body`, so that a project that rewrites it keeps them: the skip links (block `skip_links`), the
toasts (block `toasts`), the global search (block `search_dialog`), the confirmation of the actions (block
`modal_confirmation`) and the back to the top button (block `scroll_top`). **Remove them from your `body` or `main` block** if you copied them there:
`{% include '@LleCrudit/layout/sb_admin/_flash.html.twig' %}` and
`{% include '@LleCrudit/modal/_confirm.html.twig' with {id: 'modal-confirm'} %}` (the first one no longer exists, the
second one would give two confirmation dialogs).

`<html>` gets `lang`, `dir` (right to left) and `data-theme` (the theme chosen by the user, cookie
`crudit_ui_theme`) from CruditUiBundle. The cookie `sidebarToggled` and the class `sidebar-toggled` of `<body>` are
gone: see "The menu" below.

### The menu *(lot 2.1.b)*

Three states of the same markup, driven by the Stimulus controller `sidebar` (declared in `assets/package.json`, nothing
to register with AssetMapper or Flex; with Webpack Encore, enable it in `controllers.json` like the others):

- **full menu** from 1024 px, **rail of icons** (72 px, `--sidebar-rail-w`) between 1024 and 1279 px by default, and
  **drawer** below 1024 px, opened by the burger of the header or by the skip link "Skip to menu";
- the choice of the user (button at the bottom of the menu, not shown below 1024 px) is in the cookie `crudit_sidebar`
  (`auto`, `collapsed`, `expanded`), read by the layout (`crudit_sidebar()`) and put in `data-sidebar` of
  `.crudit-shell`: the page arrives in the right state, without a jump. `auto` follows the width of the window; the
  cookie is deleted when the user's choice is what `auto` gives at that width, so the menu follows the window again;
- the menu is **rendered once**. It is a `<div role="complementary">`, not an `<aside>`: the drawer gives it the role
  `dialog` when it is open (`aria-modal`, the rest of the page `inert`, focus trapped, Escape and the backdrop close
  it, the focus goes back to the burger), and an `<aside>` cannot have that role;
- the **filter of the menu** (block `menu_filter`, to empty to remove it) hides the items that do not match, opens the
  sub-menus that hold matches and announces the count; the button that reduces the menu is the block `menu_toggle`;
- in the rail, the sub-menus are panels next to their button, and the items have a tooltip (component `Tooltip`,
  `beside`). An item without icon shows the first letter of its label.

Markup of the items (`layout/sidebar/`), if you override them: `data-menu-kind` (`item`, `heading` or
`separator`) on the `<li>`, `data-menu-label` on the items (the filter reads it), `aria-current="page"` on the link of
the current page, and the classes `crudit-nav__*`. A sub-menu is an `<li>` with the controller `disclosure` of
CruditUiBundle: a button (`aria-expanded`) and a panel `.crudit-nav__submenu`. **Your SCSS** on `.nav-link`,
`.sidebar-item`, `.btn-toggle`, `#sidebar-collapser` or `.sidebar-heading` has no effect any more.

New translation keys, domain `LleCruditBundle` (`crudit.layout.*`): `sidebar`, `open_menu`, `close_menu`,
`filter_menu`, `filter_none`, `filter_one`, `filter_many`, `collapse_menu`, `expand_menu`, `contains_current_page`,
`new_tab`.

| Before (`layout/sb_admin/…`) | After (`layout/…`) |
|---|---|
| `layout.html.twig` | `base.html.twig` |
| `brand.html.twig` (block `logo`), `menu.html.twig` (blocks `side_header`, `side_footer`) | blocks in `base.html.twig`, content in `sidebar/_logo.html.twig`, `sidebar/_menu.html.twig` |
| `header.html.twig` (blocks `header_nav`, `header_right`) | blocks in `base.html.twig`, content in `header/_burger.html.twig` and the block `user_menu` *(lot 2.2.a)* |
| `elements/_user`, `elements/_exit_impersonation` | `header/_user_menu`, `header/_impersonation` (the banner, *lot 2.2.a*) |
| `elements/_multisearch` (TomSelect, `urls` passed to the `include`) | **replaced by the global search**: button `header/_search` (block `header_search`) and palette `layout/_search` (block `search_dialog`), see [Global search](#global-search-lot-22c). Delete your override of `_multisearch` and your `include` |
| `footer.html.twig` | block `footer` of `base.html.twig`, `footer/_version.html.twig` |
| `elements/_link`, `_link_element`, `_external_link`, `_title`, `_category`, `_header`, `_h_separator` | `sidebar/_link` (link or sub-menu), `sidebar/_item` (link and external link), `sidebar/_submenu`, `sidebar/_title`, `sidebar/_category`, `sidebar/_header`, `sidebar/_separator` |
| `bricks/_bricks` | `crud/_bricks` |
| `elements/_v_separator`, `_search`, `_message`, `_notification` | removed, **no replacement**: delete your `{% include %}` of `_v_separator` (the top bar has no separator any more). `elements/_search` (an SB Admin demo form) is not `header/_search`, which is the button of the global search |

The folder `layout/sb_admin/` no longer exists: one folder per area of the layout (`sidebar/`, `header/`, `footer/`), and
`base.html.twig` with the fragments that belong to no area (`_skip_links`, `_toasts`, `_back_to_top`). The two new
fragments of the menu are `sidebar/_filter` (block `menu_filter`) and `sidebar/_toggle` (block `menu_toggle`).

Removed `Dto/Layout` elements: `TemplateElement`, `SearchElement`, `UserElement`, `VerticalSeparatorElement` (search is `Ctrl K`, the user menu is part of the header, the top bar has no separator). Kept: `LinkElement`, `TitleElement`, `CategoryElement`, `HeaderElement`, `ExternalLinkElement`, `HorizontalSeparatorElement` (a rule between two groups of the menu).

**Flash messages are toasts** (`layout/_toasts.html.twig`, component `Toasts` of CruditUiBundle; removed:
`layout/sb_admin/_flash.html.twig`, the element `#crudit-flash` and the class `crudit-flash`). Types: `success`,
`info` / `notice`, `warning`, `danger` / `error`; an error stays until it is closed. The keys `crudit.*` are
translated in the domain `LleCruditBundle`, the others in `messages`. **They are escaped**: a message with HTML
shows its tags (before, a type containing `nt` was output raw). Write the message as text.

If you overrode one of these files in `templates/bundles/LleCruditBundle/layout/sb_admin/`, rewrite it
on the new one: their markup changed completely.

The footer has **no copyright text** any more (block `footer_text` and key `crudit.footer.copyrights` removed: put your own text in the block `footer`), and **no default link**: add yours (accessibility statement, legal notice…) by
configuration or in the `footer` block.

### The items of the menu *(lot 2.1.a)*

- **Icons are Iconify names** (see *Icons* in §1): `Icon::new('users')` becomes `Icon::new('fa7-solid:users')`,
  `Icon::new('fas fa-book fa-lg')` becomes `Icon::new('fa7-solid:book')` (no size modifier: every icon of the menu has
  the same size). A logical name of CruditUiBundle (`Icon::new('user')`) also works. An icon that cannot be rendered
  (a Font Awesome class) is logged and replaced by the first letter of the label, as an item without icon.
- **`Icon::TYPE_IMG` is not rendered in the menu any more**: put the SVG in a folder of `assets/icons/` and give its
  name with the folder as prefix (`assets/icons/menu/home.svg` is `Icon::new('menu:home')`; a name without prefix is
  read as a logical name of CruditUiBundle). `Icon::new('/img/icons/home.svg', Icon::TYPE_IMG)` (arcade5) or
  `/bundles/llehermes/img/hermes.svg` (HermesBundle) are the cases to convert.
- **Run `bin/console ux:icons:lock`**: the icons of the menu are found by the finder of CruditBundle
  (`MenuIconFinder`, it reads your menu providers), the command imports them like the icons of the templates. It
  runs without a user (`ux:icons:lock`, `cache:warmup`): the icons of the items a provider adds only for some users
  (`if ($this->security->isGranted(…))`) are not found, declare them in `lle_crudit_ui.icons.map` or in the aliases
  of `ux_icons`; and what a provider computes (a badge counted in the database) also runs then.
- **Badges** (`Dto/Badge`): `Badge::new('12', 'danger', 'menu.visits_to_plan')`: the text shown, a tone
  (`neutral` by default, `info`, `success`, `warning`, `danger`) and a text read after it by screen readers only
  (a translation key: "12" alone means nothing). Any tone of the `Badge` component of CruditUiBundle works
  (`primary`, the extended palette, or a colour of the project with its CSS rule); a tone without its rule gives the
  neutral colours, without any error. The Bootstrap classes of 1.x (`'badge-danger'`, `'bg-danger'`) are **not
  converted**: they give a neutral badge, and a deprecation names the tone to write (look for "is a Bootstrap
  class" in the deprecations of the profiler or of the logs): `'danger'` for `'bg-danger'`, `'neutral'` for
  `'bg-secondary'`, `'bg-light'` and `'bg-dark'`.
  `cssClass` and `getCssClass()` are removed, and so is the default `badge-success`. In the rail, the badges become
  one dot, of the tone of the **first** badge (put the most important one first), and are shown in the tooltip.
- **The entry of the current page** (`aria-current`, sub-menu open, and the breadcrumb of lot 2.2.b): a link is active
  on its route and on the other pages of its CRUD (`app_client_index` on `app_client_show`, `_edit`, `_new`…). In
  1.x the route was cut at its last `_`, so a link to `app_home` was active on every `app_…` route: it no longer is.
  A link whose route ends with another word than an action of a CRUD (`app_client_list`) is active on that route
  only. A link to `lle_crudit_crud_index` without `resource` is never active (it was an error). A link to the list of a
  CRUD whose routes have no prefix (`client_index`, `client_show`) is active on its route only, as `app_index` is: give
  your routes a prefix (`app_client_index`), or make the link go to `lle_crudit_crud_index` with its `resource`. An
  action of the project with a `_` in its name (`app_client_import_csv`) is read as another CRUD
  (`app_client_contact_…`): `app_client_index` is not active on it. A link of the menu to another page of a CRUD
  (`app_client_new`) is active with the list of that CRUD, two links are then current: put the lists in the menu, the
  creation goes through the button of the list. *(lot 2.2)*
- **What the user cannot see is removed before rendering** (`MenuBuilder`, used by `crudit_menu_items()`): elements
  the user is not granted (`setRole()`), children included, a sub-menu or a title whose children are all removed (a
  title with children labels them only), a heading without children (title, category, header) followed by no item
  (an item or a heading with children; a separator ends the section), a separator at the start, at the end or after
  another separator. An implementation of `LayoutElementInterface` must add `withChildren()` (a copy of the element
  with other children: the menu is filtered on copies).
  The templates no longer call `is_granted()`. A `TitleElement` renders its children after it (it crashed before).
- `setCssClass()` with Bootstrap classes (`d-none d-md-block`) has no effect any more: remove it.
- The constructor of `Lle\CruditBundle\Twig\CruditExtension` takes a `MenuBuilder` instead of the `MenuRegistry`:
  nothing to do through the container, only a class that extends or decorates it is concerned.

### Logo and footer *(lot 2.1.c)*

The logo, the favicon, the version and the links of the footer are **configuration**, `lle_crudit.layout` (nothing by
default). The images are given to `asset()`: a logical path of AssetMapper (`images/logo.svg`), a public path
(`/img/logo.png`) or an address.

```yaml
# config/packages/lle_crudit.yaml
lle_crudit:
    layout:
        logo: 'images/logo.svg'           # the width of the menu, 40 px high at most
        logo_dark: 'images/logo-dark.svg' # dark theme (without it, logo in both themes)
        logo_small: 'images/mark.svg'     # square, collapsed menu (without it, the initial of app_name)
        favicon: 'images/favicon.svg'
        version: '%env(default::APP_VERSION)%'
        release_date: '%env(default::APP_RELEASE_DATE)%' # Y-m-d, shown "updated on 21 October 2026"
        footer_links:
            - { label: 'footer.accessibility', route: 'app_accessibility' } # translation key (messages) or text
            - { label: 'footer.legal', url: 'https://example.org/legal' }   # a route (route_params) or an url
```

- **Remove your blocks `brand`, `logo` and `favicon`** when they only put your image: `/img/logo.png` is no longer
  the default, neither for the logo nor for the favicon (without `favicon`, the browser asks for `/favicon.ico`), and
  the `apple-touch-icon` link is gone: add it in your block `favicon` if you need it. An inline `style` (kisscut6:
  `style="height:25px"`, a background colour) is refused by a strict CSP and is not needed any more: the logo takes
  the width of the menu.
- **The link of the logo is named "\<app_name\>, home"** (key `crudit.layout.home`) and the images are decorative
  (`alt=""`): do not put `alt="Logo"` back if you keep your block. Without `logo`, the name of the application is
  shown as text. It goes to `/`, as before (helyon used `path('homepage')`: keep your block `brand` for another
  address).
- **Logo per theme in CSS**: both images are in the page, the stylesheet shows the one of the theme (chosen by the
  user or by the system), without reloading; printed with the light one. `logo_dark` without `logo` is refused.
- **Footer**: the version comes from `version`, and from the Twig global `app_version` when it is empty.
  `release_date` adds "updated on …", in the language of the page; a date that is not `Y-m-d` is logged and not
  shown. No link by default; without link, version nor date, there is no `<footer>`. To remove it, empty the block
  `footer` (arhon).

### The header *(lot 2.2.a)*

The bar of the header (52 px, `--topbar-h`): the burger and the logo below 1024 px (the menu is then a drawer: the
logo is the block `brand`, rendered a second time, so your override counts there too: no `id` in it, it would be in
the page twice), the block `header_nav`, the
block `header_search` (the button of the [global search](#global-search-lot-22c)), then at the end the block
`header_right`,
which holds the block `user_menu`. Above the bar, the block `impersonation`. Out of the header: `header/_actions.html.twig`
(its content is the block `user_menu`), the block `user` (in an included template, it could not be overridden) and the
image `bundles/llecrudit/img/undraw_profile.svg` (the avatar shows the initials).

**The user menu** (`header/_user_menu.html.twig`, a `Dropdown` of CruditUiBundle) shows the initials, the name, the
role and the email of the user, the profile, the way back during an impersonation, the appearance (light, dark,
system: the controller `theme` of CruditUiBundle, declared in your `controllers.json`) and the logout. Nothing is shown
without a user. Name, role and email come from your user if it implements
`Lle\CruditBundle\Contracts\CruditUserInterface`; without it, the menu shows its name only (`__toString()`, else
`getUserIdentifier()`):

```php
use Lle\CruditBundle\Contracts\CruditUserInterface;

class User implements UserInterface, CruditUserInterface
{
    public function getDisplayName(): string { return $this->prenom . ' ' . $this->nom; }
    public function getRoleLabel(): ?string { return $this->profil?->getLabel(); } // CredentialBundle; kisscut6: $this->groupe?->getLibelle()
    // getEmail(): ?string, already in your entity
}
```

To change one part of the menu (a photo instead of the initials, more items), override
`@LleCrudit/layout/header/_user_menu.html.twig`; to replace it, override the block `user_menu`.

**The logout is a POST with a CSRF token** (it was a GET link to the route `logout`): a page of another site could log
your users out with an image. Configure the logout on your firewall, with the token:

```yaml
# config/packages/security.yaml
security:
    firewalls:
        main:
            logout:
                path: logout # your route, or a path such as /logout
                enable_csrf: true
```

The menu sends the form to the logout of the firewall, with the CSRF field you configured (`csrf_parameter`,
`csrf_token_id`) in the body. Without `logout` on the firewall (SSO, stateless), the menu has no logout (a debug message is logged). A GET
link to the logout of your own templates no longer works with `enable_csrf`: make it a form (`method="post"`, the
hidden field `_csrf_token` with `csrf_token('logout')`, or your own parameter and id).

If `path` is your route and it is declared with `methods: [GET]` (or `#[Route(..., methods: ['GET'])]`), remove that
constraint: the router answers 405 to the POST before the firewall logs the user out. Or give a path without route
(`path: /logout`): the firewall handles it by itself.

The translation keys `crudit.action.profile` and `crudit.action.exit_impersonation` are removed (the menu uses
`crudit.layout.profile`, `crudit.layout.back_to_account` and `back_to_account_of`): move your overrides.

**The profile** (`add_connect_profile_link`, global `connect_url`) is an ordinary link to `<connect_url>profile`, in
a new tab, the application stays open (it was a popup opened by `window.open`, refused by a strict Content Security
Policy).

**The impersonation** (`switch_user` of Symfony). The option **`add_exit_impersonation_button` is removed**: remove
it from `config/packages/lle_crudit.yaml` (else Symfony stops on "Unrecognized option"). It showed a button "Exit
impersonation" in the header only if you asked for it; who uses which account is a matter of safety, so Crudit now
shows it always, without option. During an impersonation:

- **a banner above the header**, on every page: "You are browsing with the account of **Bob Durand**. Actions are
  recorded under this account." and a button **"Back to my account"**;
- **the avatar** of the user menu has a flag, read "(impersonation)" by screen readers;
- **the user menu** repeats the way back: "Back to my account (Alice Martin)", with the name of the user who
  impersonates.

The way back is the address of Symfony, `impersonation_exit_path()` (a GET: `?_switch_user=_exit`), which then goes to
the route of **`exit_impersonation_path`** (unchanged, `homepage` by default): set it to your home route if it has
another name. If the route does not exist, the way back goes to the root of the application (it was an error on every
page).

```yaml
# config/packages/security.yaml: what makes the impersonation possible (unchanged)
security:
    firewalls:
        main:
            switch_user: true # ?_switch_user=<identifier> with the role ROLE_ALLOWED_TO_SWITCH

# config/packages/lle_crudit.yaml
lle_crudit:
    exit_impersonation_path: 'app_home' # where "Back to my account" goes
    # add_exit_impersonation_button: true  ← remove
```

The names come from `CruditUserInterface` (`getDisplayName()`), else from `__toString()`. To change the banner,
override `@LleCrudit/layout/header/_impersonation.html.twig` or the block `impersonation` (empty it to hide it, at your
own risk), and its texts with the keys `crudit.layout.impersonation`, `impersonation_text` (with `%name%`),
`impersonation_detail` and `back_to_account` (domain `LleCruditBundle`). The Twig function
`crudit_add_exit_impersonation_button()` is removed with the option: in your templates, test the impersonation with
`is_granted('IS_IMPERSONATOR')`.

### Title of the page and breadcrumb *(lot 2.2.b)*

**The header of the CRUD pages** (`brick/links/index.html.twig`, the `LinksBrick` first on the list, the record and
the forms) is the `PageHeader` of CruditUiBundle: the breadcrumb, the title in the **only `<h1>` of the page**
(`#page-title`; it was a `<h4>` in a Bootstrap `navbar`) and the actions (see [Actions](#5-actions), lot 3.1.a). The
classes `navbar`, `navbar-brand`, `bg-light` of this header are gone: retarget your CSS on `.crudit-ui-page-header`.
`getCssClass()` of the resource is on the header. To replace the breadcrumb or the actions only, extend the template
and override its block `breadcrumb` or `page_actions`:

```twig
{# templates/bundles/LleCruditBundle/brick/links/index.html.twig #}
{% extends '@!LleCrudit/brick/links/index.html.twig' %}
{% block breadcrumb %}<twig:LleCruditUi:Breadcrumb :items="[…]"/>{% endblock %}
```

- **`<title>`**: "Page – Application" (`Clients – Gestio`), the page first, so that the tab and the screen reader give
  it before the application; it was "Application - Page". Without a title of the page, the name of the application
  alone (`app_name`, else `Crudit`; `CRUD-IT` is gone). A project that sets its own block `page_title` follows the
  same order.
- **Breadcrumb**: computed from the menu of the user, nothing to configure (it follows your menu providers): the home
  page, the group, the title and the sub-menu that hold the entry of the page, the entry, then on a CRUD the record
  (its page), "Edit" or "New". On a page of your own, `crudit_breadcrumb()` gives it (list of `{label, url?}`, the
  format of the `Breadcrumb` of CruditUiBundle), with the items of your page after it:
  `<twig:LleCruditUi:PageHeader title="…" :breadcrumb="crudit_breadcrumb([{label: client}])"/>`.
- **Focus of the title**: after a visit of Turbo, the controller `page-title` (on `<body>`, declared in
  `assets/package.json`) gives the focus to `<h1 id="page-title">`, so a screen reader starts at the new page. Not on
  a full load, nor on an address with an anchor. Nothing to do without Turbo.

### Global search *(lot 2.2.c)*

The search field of the top bar (TomSelect, `data-url` of each entity, results in the field) is replaced by the **global
search**: a button in the header and the palette `Ctrl K` / `Cmd K`, a window with results by group. It is shown by
default, with the screens of the menu. To search your entities, **import the route and list them**.

```yaml
# config/routes/lle_crudit.yaml
lle_crudit:
    resource: '@LleCruditBundle/Resources/config/routes.yaml'
```

```yaml
# config/packages/lle_crudit.yaml
lle_crudit:
    search:
        entities:                       # the groups, in this order
            - App\Crudit\Config\ClientCrudConfig             # the CrudConfig, alone…
            - { config: App\Crudit\Config\InvoiceCrudConfig, title: 'menu.invoices', limit: 3, subtitle: 'customer.name' }
        screens: true                   # the group of the links of the menu (true by default)
        limit: 10                       # results per group of entities (10 by default, 20 at most)
        min_length: 2                   # characters before the first search (2 by default)
        enabled: true                   # false: no button, no Ctrl K
```

- **The entities are listed, never "all that have an autocomplete"**: the old `urls` of the `include` (entity, title,
  `destUrl`, `url`, `limit`) become this list. The search asks the `autocomplete` of the datasource of each
  CrudConfig (`getAutocompleteSearchFields()`, `getDefaultAutocompleteSort()`): a datasource that has no search field
  raises `BadConfigException` when it is searched: the search logs the error and **leaves that group out**, the
  others and the screens still answer (when **every** group fails, the route answers 500 and the palette says so; in
  debug, the first error is always thrown). A class that is not a CrudConfig (a service tagged `crudit.config`) is refused
  when the container is built (`cache:clear`). `limit` is a ceiling **before the voters**: a restrictive voter can leave
  a group with fewer results. **Your own `/autocomplete` routes stay**: the form
  types use them; the search no longer does.
- A result opens the page `show` of the CrudConfig (`getPath('show', ['id' => …])`: your route `<root_route>_show`
  must exist). Its title is `(string) $resource`; `subtitle` is a property path (PropertyAccess) for a second line.
  The group is shown to a user granted `ROLE_<NAME>_SHOW`, each result is checked with the resource as subject (your
  voters apply).
- **The title of the group** is `title` (translation key of the domain of the CrudConfig, or text); without it, the
  translation of `getTitle('list')`, else the name of the CrudConfig.
- **The screens** are the links of the menu that the user sees (rights included, 5 at most, whatever `limit`), found by their label without regard
  to the accents or the case; the name of the sub-menu is the second line.
- The route is `GET /crudit/search?q=` (name `lle_crudit_search`, `SearchController`): JSON, never cached. **Without
  the import of the route, the search is simply not shown** (no error on the pages).
- **Blocks**: `header_search` (the button, in the bar of the header) and `search_dialog` (the palette, out of the block
  `body` like the toasts): empty them to remove the search. Ctrl K works wherever the header comes from. A page has one
  palette with the shortcut. The button shows `⌘ K` on a Mac (`Ctrl K` elsewhere) and hides itself when the page has no
  palette (`header_search` kept, `search_dialog` emptied): controller `search-trigger`.
- Removed with it: the `multisearch` script of `sb-admin` and the translation `crudit.multisearch.placeholder`
  (`crudit.search.*` in their place). If you override `_multisearch.html.twig` (arhon-backend), delete the override and
  use the configuration above; to change the rendering, override `layout/_search.html.twig` (the component
  `LleCruditUi:CommandPalette`, documented in CruditUiBundle).

## 3. Theme: SCSS variables to CSS variables

*Completed by lot 1.2, except the layout variables (lot 2.1).*

Remove the `@import '.../crudit-bundle/assets/sb-admin/css/app.scss'` and the Sass variables declared
before it. The theme is now the design tokens of CruditUiBundle, CSS custom properties overridden with no
compilation (CruditUiBundle `docs/customization.md`):

```css
:root {
    --brand: #b3261e;
}
```

`--brand` is the only colour to provide: the primary colours (buttons, links, focus ring, first chart series) are
derived from it, in the light and in the dark theme. Choose it dark enough for white text (4.5:1).

| Sass variable | CSS variable |
|---|---|
| `$primary` | `--brand` |
| `$body-color` | `--c-text` (`--c-text-muted` for secondary text) |
| `$success`, `$danger`, `$warning`, `$info` | `--c-success-*`, `--c-danger-*`, `--c-warning-*`, `--c-info-*` (`-bg`, `-text`, `-border`; `-solid` for success and danger) |
| `$secondary`, `$dark` | `--c-neutral-bg` / `--c-neutral-text`, `--c-inverse-bg` / `--c-inverse-text` |
| `$blue`, `$teal`, `$green`, `$yellow`, `$orange`, `$red`, `$pink`, `$purple`, `$indigo` | `--c-<hue>-bg` / `--c-<hue>-text`, 11 hues with a contrast of 4.5:1 in both themes (`$cyan`: `teal` or `blue`) |
| `$border-color` | `--c-border` (`--c-border-strong` for the form controls) |
| `$border-radius` | `--radius-sm` (controls), `--radius-md` (panels), `--radius-lg` |
| `$box-shadow-sm` | `--shadow-sm` (`--shadow-md`, `--shadow-lg`) |
| `$font-family-sans-serif` | `--font-sans` (Inter by default, the system font when the project does not load it) |
| `$font-size-base` | `--font-size-md` (16 px) |
| `$spacer` | `--space-4` (scale `--space-1` to `--space-8`, 4 px steps) |
| `$topbar-bg-color`, `$topbar-color` | none: the header is on `--c-surface`, in `--c-text`, like the menu; to colour it, a rule on `.crudit-shell__header` in your CSS (outside any layer, it wins), with a contrast of 4.5:1 for its text *(lot 2.2.a)* |
| `$sidebar-bg-color`, `$sidebar-color`, `$sidebar-bg-event-color` | *to be filled (lot 2.1)* |

A colour you override is defined twice: on `:root` for the light theme and on `:root[data-theme='dark']` for the dark
theme. **Dark mode is new**: it follows the system preference, and the user can choose. If you do not extend the
layout of Crudit, put the choice on `<html>` (`data-theme="{{ ui_theme() }}"`, see CruditUiBundle
`docs/installation.md`).

Variables with no equivalent (`$input-*`, `$card-*`, `$btn-*`, `$table-*`, `$alert-*`, `$h2-font-size`…)
are gone: those components are driven by the design tokens. The `media()` mixin is gone too
(breakpoints: 768, 1024, 1280, 1600).

Logo (with a dark-theme variant) and primary color are also configurable: see `lle_crudit.theme`
*(to be filled)*.

## 4. Bootstrap

*Draft, completed by lot 1.2.*

Crudit no longer loads Bootstrap (CSS, JS, form theme) and no longer depends on `jquery`, `popper`,
CKEditor or EasyMDE. Your own templates keep working **only if you load Bootstrap yourself**, in the
`stylesheets` and `javascripts` blocks of your layout.

**Load Bootstrap in a CSS layer**, between the two layers of CruditUiBundle, and declare their order before the
stylesheet of CruditUiBundle (CruditUiBundle `docs/customization.md`, *Keeping Bootstrap*):

```css
@layer crudit-ui-base, bootstrap, crudit-ui;
@import url('bootstrap/dist/css/bootstrap.min.css') layer(bootstrap);
```

Loaded as usual (outside a layer), its reboot wins over the components of Crudit (`button { border-radius: 0 }`
removes the radius of their buttons). In its layer, the classes of Bootstrap win over the reset of Crudit and the
components of Crudit over the reboot of Bootstrap.

Bundle classes are prefixed (`crudit-ui-…`), so they do not clash with Bootstrap, and your CSS, outside the layers,
wins over both without `!important`.

In the templates you override, the grid and the utilities of Bootstrap have a prefixed equivalent (CruditUiBundle
`docs/styles.md`): `row` → `crudit-ui-grid`, `col-lg-6` → `crudit-ui-col-lg-6`, `mb-3` → `crudit-ui-mb-3`,
`d-none d-md-flex` → `crudit-ui-d-none crudit-ui-d-md-flex`, `visually-hidden` → `crudit-ui-visually-hidden`,
`d-print-none` → `crudit-ui-print-hidden`. The spacing scale is not the same: `crudit-ui-mb-3` is `--space-3` (0.75rem).

Things that stop working without Bootstrap loaded: `data-bs-toggle`, `data-bs-target`,
`bootstrap.Modal`, `bootstrap.Tooltip`… in your own templates and scripts, and every Bootstrap
class in your templates (`row`, `col-*`, `card`, `btn`, `form-control`, `d-flex`, `mb-*`…).

## 5. Actions

*Lot 3.1.a.*

The actions are the `Button`, `IconButton`, `Dropdown` and `MenuItem` of CruditUiBundle: no `btn` class, no
`data-bs-toggle`, no Font Awesome `<i>`.

**The look: `setVariant()`, not `setCssClass()`.** `setCssClass('btn btn-sm btn-primary')` (found in most projects)
no longer styles anything: the classes `btn` and `btn-*` are **dropped**, with a deprecation, there is no
compatibility layer. The other classes are kept on the element (a hook of yours). Give the role of the action
instead:

| 1.x | 2.0 |
|---|---|
| `setCssClass('btn btn-primary …')` on the main action of the page | `setPrimary()`: one primary action per page (the first one wins), in the bar even on a phone |
| `setCssClass('btn btn-primary …')`, `btn-secondary`, `btn-light` | nothing (`secondary`, the default) |
| `btn-danger`, `btn-outline-danger` | `setVariant('danger')`, `setVariant('danger-outline')` |
| `btn-warning`, `btn-link` | `setVariant('warning')`, `setVariant('link')` |
| `btn-sm`, `mt-2 ms-1 mt-md-0`, `crudit-action` | nothing: the size and the spacing are the bar's |

The variants are those of the `Button` of CruditUiBundle (`Lle\CruditUiBundle\Component\ButtonVariant`: `primary`,
`secondary`, `ghost`, `warning`, `danger`, `danger-outline`, `link`); another value throws an exception.
`make:crudit` and the EasyAdmin converter write `setPrimary()` for `btn-primary` and `setVariant()` for the others
(`btn-outline-danger` → `danger-outline`). `setVariant('primary')` on an action that is not the primary one of the
page gives a secondary button: one primary button per page.

**The header of the pages** (`brick/links`, the `PageHeader`), as `PageActions.vue` of the mockup:

- the actions in their order, the primary one (`setPrimary()`; by default *Add* on the list, *Edit* on the record)
  in primary, the others in the variant of their own;
- `setDropdown(true)`: in the menu **"More actions"** (an icon button, named), by group (`setGroup('group.x')`, a
  heading, after those without group);
- a `DropdownAction`: a button at its label with a menu, its groups (string keys) under a heading;
- on a phone (below 768 px), only the primary action stays in the bar, the others go into "More actions";
- `PrintAction::new()`: prints the page (controller `print`), no inline script.
- the way back to the list goes back by the history of the navigation; without it, to the list, checked against
  its role, and without the `?id=…` of the record that 1.x added to its address. It is marked with `setBack()`: the
  action `list` of the CRUD and the button of `LinksConfig::addBack()` are; a way back of yours (renamed, or built
  without `AbstractCrudConfig`) needs `->setBack()`: the label `action.list` does not make a way back any more, and
  the constant `CrudConfigInterface::LABEL_ACTION_LIST` is removed. The default one (list, record, `addBack()`) is
  labelled `action.back` (it was `action.list`): like the other default actions (`action.add`, `action.edit`…),
  translate it in the `messages` domain of your project (e.g. "Go back"). It goes back to the previous page, not
  always a list.

**The lines of a list** (`brick/list_items/_actions.html.twig`, the lists and the sub-lists), as `RowActions.vue`:
the edition (`EditAction`) as an icon button named "Edit Bob", the other actions in the menu of the line named "More
actions for Bob". The label of an action of a line is no longer hidden behind its icon.

| Action of a line | 1.x | 2.0 |
|---|---|---|
| the edition, nothing set | shown | shown |
| another action, nothing set | shown | **in the menu of the line** |
| `setDropdown(false)` | shown | shown (an icon button named "Archive Bob", a small button at its label without icon) |
| `setDropdown(true)` | in the menu | in the menu, the edition too |

To keep an action of a line shown, as in 1.x, add `->setDropdown(false)`. A `DropdownAction` shown is an icon
button with its menu, named after it and the line. `setDropdown()` now takes `null` (the default: the choice of the
bundle), `getDropdown()` gives it; in the header, `null` is shown, as before. An action of yours that overrides
`setDropdown(bool $dropdown)` has to take `?bool`, else PHP stops on the signature.

**Disabled, hidden** (decision of 20/10: `hideIfDisabled` is for the actions of context only):

| Why the action cannot be used | 2.0 |
|---|---|
| `setDisplayIf()` (or `setDisplayIfByRequest()`) returns false | hidden, as in 1.x |
| its role (`setRole()`, or the role of its path) is refused | hidden when `hideIfDisabled` (the action, else `hide_if_disabled`, else `delete_hide_if_disabled` for a deletion), else disabled with the reason "You do not have the rights for this action" |
| a rule of the business: `canEdit()` / `canDelete()` of the resource, `setDisabledReason()` | **always shown**, disabled, with its reason |

- `canEdit()` / `canDelete()` return `true`, or the reason (a key of translation of the CRUD), or `false` (a generic
  reason). In 1.x, `hideIfDisabled` also hid an action refused by `canDelete()`: it is shown now, with its reason.
- `setDisabledReason('client.archived')`, or a callable given the resource of the line or of the record, which
  returns the reason or null: for any action. A string is always a reason, never called (`'count'` is a key); a
  callable is a closure or `[$object, 'method']`.
- An action of yours that overrides `isDisabled()` (and `getTitle()` for its reason), as in 1.x, still works: it is
  disabled by it, with the reason of `getTitle()`, else a generic one. Both overrides are **deprecated**: use
  `setDisabledReason()`, or override `getDisabledReason()`.
- `hide_if_disabled` is now `true` by default: an action refused by a right is hidden unless you set it to `false`.
- A disabled action stays focusable (`aria-disabled`), its reason in a tooltip and read with it (in a menu, under its
  label); it has no colour of danger.

**Confirmation** (`setConfirmModal(true)`): the question names the element, "Delete “Bob”?" (the key
`modal.confirm.<label>` of your domain, given `%entity%`, else `crudit.modal.confirm.question_entity`; `%entity%` is
the element as a string, or `#<id>` when it has no `__toString()`), the button
that confirms is the action ("Delete"), in danger for an action in `danger`; the focus is on *Cancel*.

**Modal of an action** (`setModal('client/_email_modal.html.twig')`): a template that extends
`@LleCrudit/modal/_base_modal.html.twig`, with free content, with or without fields (a `<form>` to the route of the
action, its submit button in the block `footer` with `form="…"`). Variables: `id` (`modal_<id of the action>`, then
the id of the line in a list), `action`, `params`. It is opened by the button of the action (`commandfor`), the
focus goes back to it, or to the menu, when it closes.

**Icons**: `Icon::new()` takes a logical name of CruditUiBundle (`add`, `delete`, `back`, `download`, `print`…) or
an Iconify name (`fa7-solid:file-export`), locked by `ux:icons:lock` (`ActionIconFinder`). The Font Awesome names of
1.x are no longer known: `plus` → `add`, `trash-alt` → `delete`, `arrow-circle-left` → `back`, `file-export` →
`download`, `search` and `edit` are unchanged. The type (`Icon::TYPE_FA`, `TYPE_FAR`) has no effect,
`Icon::getCssClass()` is deprecated.

**`ActionInterface`** has new methods (`getVariant()`, `setVariant()`, `isPrimary()`, `setPrimary()`,
`getTranslationDomain()`, `setTranslationDomain()`, `isBack()`, `setBack()`, `getGroup()`, `setGroup()`,
`getDisabledReason()`, `setDisabledReason()`): a class that implements it without extending `AbstractAction` has
to add them.

**New keys** (`LleCruditBundle`): `crudit.action.more`, `more_for`, `named`, `print`, `reason.forbidden`,
`reason.unavailable`, `crudit.modal.confirm.question`, `question_entity`.

## 6. Configuration

*Draft, completed by lots 2.1 and 3.2.*

| Key | Change |
|---|---|
| `css_class_columns_form` | **Removed** (Bootstrap grid classes), Symfony refuses the key: **`form_columns`** (1 to 4, **4 by default**, was 3 on a large screen): the most fields on a line of a form, fewer when the room is short, one on a phone. `col-12` is `form_columns: 1`, `col-md-6` is `2`, `col-sm-12 col-md-6 col-lg-4` (the former default) is `3`. For one CRUD, see [Forms](#forms-lot-32a) |
| `css_class_columns_show`, `css_class_columns_card` | **Removed** (Bootstrap grid classes): the start stops on them. `show_columns` (fields per line of a record, 1 to 4) and the option `span` of a field instead, see [The record](#the-record-lot-33a) |
| `number_cards_per_row` | Removed: the sections of a record are in 2 columns on a wide screen as soon as there are 2, a section alone on its line with `getShowWideSections()`. See [The record](#the-record-lot-33a) |
| `show_columns` | New: fields per line in a section of a record, 1 to 4 (`4`) |
| `default_currency_alignment`, `default_integer_alignment`, `default_number_alignment` | Kept. `left` / `right` are rendered as logical `start` / `end` (right-to-left support) |
| `hide_if_disabled` | **`true` by default** (was `false`), and only for the actions refused by a right: see [Actions](#5-actions) |
| `delete_hide_if_disabled` | `null` by default: as `hide_if_disabled`. Only for the deletions refused by a right |
| `add_connect_profile_link`, `exit_impersonation_path`, `ignore_referer_routes` | Unchanged |
| `generate_default_role` | **Removed** (since 1.24): the roles are always generated, see [Security of the routes](#security-of-the-routes-crudit699). Remove the key |
| `add_exit_impersonation_button` | **Removed**: the banner of the impersonation is always shown during one (and the way back in the user menu), see [The header](#the-header-lot-22a). Remove the key |
| `layout` (`logo`, `logo_dark`, `logo_small`, `favicon`, `version`, `release_date`, `footer_links`) | New: logo, favicon and footer, see [Logo and footer](#logo-and-footer-lot-21c) |
| `search` (`entities`, `screens`, `limit`, `min_length`, `enabled`) | New: the global search, see [Global search](#global-search-lot-22c) |
| `saved_filters` (`enabled`, `max`, `max_size`, `entity_manager`) | New: the filters a user saves, see [Saved filters](#saved-filters-lot-31f) |
| `lle_crudit_ui.icons.library`, `lle_crudit_ui.icons.map` | New (CruditUiBundle): icon library and replacement of any icon, see [Icons](#icons) |

## 7. Template overrides

*Draft, completed lot by lot.*

**Modals** (`modal/_base_modal.html.twig`): same path, same variable `id` and blocks `content`, `header`, `body`,
`footer`, but a native `<dialog>` (controller `dialog` of CruditUiBundle) instead of a Bootstrap modal. *(lot 2.1.0)*

- Open it with a button: `<button type="button" commandfor="<id>" command="show-modal">` instead of
  `data-bs-toggle="modal" data-bs-target="#<id>"`; in JavaScript, `document.getElementById(id).showModal()` instead
  of `bootstrap.Modal`.
- The actions of Crudit open their modal with `commandfor` (lot 3.1.a), the workflows their confirmation too (lot
  3.4.c), and the batch actions (lot 3.1.c). `data-bs-toggle="modal" data-bs-target="#<id>"` and
  `data-bs-dismiss="modal"` still work: the controller `modal-bridge`, on `<body>`, opens and closes the dialog on a click. Yours work too, as long as
  the target is a `<dialog>` (`_base_modal`); a Bootstrap modal written by hand no longer does.
- Close it with `commandfor="<id>" command="close"` instead of `data-bs-dismiss="modal"`. The close button is in the
  header: remove your `btn-close`.
- The block `header` is the title of the dialog, inside a `<h2>` that names it (`aria-labelledby`): put text only in it, no `<h5 class="modal-title">` (a heading in a heading).
- `TelephoneType`: the behaviour is ported (controller `telephone`), its style since lot 3.2.b (see [Forms](#forms-lot-32a)).
- `.modal-header`, `.modal-body`, `.modal-footer` are gone (`crudit-ui-dialog__…`).

**Confirmation of the actions** (`modal/_confirm.html.twig`, block `modal_confirmation`): a `Dialog` with the
controller `confirm`, id `crudit-confirm` (was `modal-confirm`; `#modal-confirm-text` and `#modal-confirm-link` are
gone). The element that asks for it keeps `data-confirm-link` and `data-confirm-text` (the question, now the title of
the dialog); `data-bs-toggle` and `data-bs-target` are no longer needed. A button can also open it with
`commandfor="crudit-confirm" command="show-modal"`. New: `data-confirm-label` (the label of the button that confirms,
else "Confirm") and `data-confirm-danger` (that button in danger, else in primary). With `data-confirm-dispatch`
(the workflows), "Confirm" does not follow the link: it closes the dialog and dispatches
`2lenet--crudit-bundle--confirm:confirmed` on the element that opened it.

**Actions** *(lot 3.1.a)*: the paths of the header and of the lines are kept, their markup is the components of
CruditUiBundle (see [Actions](#5-actions)); the actions are sorted in PHP (`PageActionsBuilder`), the templates are
given an `item` (`ActionView`: `action`, `state`, `url`, `params`, `variant`, `entityLabel`) besides `action`, `url`,
`params`, `disabled`.

- Read the state of the action from `item.state` (`disabled`, `reason`), not from `action.disabled` or `action.title`:
  as in 1.x, an `ItemAction` is one instance for all the lines, each `action.*` call asks again `canEdit()` of the
  resource.
- Your template of an action (`setTemplate()`) is given `mobile_only`: a secondary action of the bar is rendered
  twice, in the bar (`false`) and in the menu "More actions" below md (`true`); give no fixed `id` in it.

| Template | 2.0 |
|---|---|
| `brick/links/_actions.html.twig` | The bar (`view.data.page_actions`). Blocks `links_actions`, `dropdown_actions`, `actions`, `kebab_dropdown_actions` **removed** |
| `brick/links/actions/_actions.html.twig` | One action of the bar (block `actions_item` kept), with its reason |
| `brick/links/actions/_action.html.twig` | A `Button` (block `action` kept; `attributes`, `icon`, `label` **removed**: the attributes go through `setCssClass()`, `setTarget()`) |
| `brick/links/actions/_dropdown_actions.html.twig`, `_dropdown_action.html.twig` | A `Dropdown`, a `MenuItem` (block `action` kept; `dropdown_actions_button`, `dropdown_actions_menu`, `dropdown_actions_item` **removed**) |
| `brick/links/actions/_list.html.twig` | No longer set on the way back to the list (`rel="noreferrer"` is given to it); kept for the projects that set it |
| `brick/list_items/_actions.html.twig` | The actions of a line (block `items_actions` kept): `row_actions.inline` (shown), `row_actions.others` (its menu), `row_actions.entityLabel` |
| `brick/list_items/actions/_actions.html.twig` | One action shown in a line (block `actions_item` kept), with its reason; a `DropdownAction` as a `Dropdown` |
| `brick/list_items/actions/_action.html.twig` | An `IconButton` (a small `Button` without icon) (block `action` kept, `attributes`, `icon`, `label` **removed**) |
| `brick/list_items/actions/_dropdown_actions.html.twig` | The menu of a line |
| `brick/links/actions/_kebab_dropdown_action(s).html.twig`, `brick/list_items/actions/_kebab_dropdown_action(s).html.twig` | **Removed**: the menu "More actions", the menu of the line |

The Twig function `crudit_hide_if_disabled()` is **removed**: `crudit_action_state(action, resource)` gives
`visible`, `disabled`, `reason`.

**The list** (`brick/list_items/index.html.twig`, *lot 3.1.b*): the table is the `LleCruditUi:Table` component of
CruditUiBundle (a table from `md` up, cards below, the same data), fed by the Twig function `crudit_table(view)`
(`TableViewBuilder`: columns, rows, groups, totals, sort, actions of the rows). The template only calls the component.

- **Kept**: the path of the template and the block `autorefresh`; the ids of the rows (`list-<name>-<id>`) and of the
  cells (`list-<name>-<id>-<field>-<label>`), so the scripts that refresh a cell still find it (the cards repeat them
  as `data-row-id` and `data-cell-id`, the page has each id once); `Field::linkTo()` (the cell is a link and the row
  opens it); the ruptures, subtotals and totals; the manual order (`getSortableField()`).
- **The first click on a column** sorts a date from the most recent, any other column in ascending order;
  `Field::setFirstSortOrder()` forces it (since 1.21.2).
- **Removed blocks**: `heading_cell`, `items_actions`, `dropdown_actions`, `actions`, `kebab_dropdown_actions`.
  The templates `_heading_cell.html.twig` and `_footer.html.twig` are deleted. To add something above the table
  (a help text, which used to hijack `autorefresh`), extend the template and put it in its block `before` (just above the table).
- **Actions of a row** are data, not templates, sorted as in section 3.1.a (`crudit_row_actions()`, rights and
  reasons by `ActionResolver`): the `EditAction` is the icon button ("Edit *name of the row*"), every other action is in
  the menu "More actions for *name of the row*", a `DropdownAction` is a group of that menu (one per named group of its
  actions). The Table shows icon buttons only: an action `setDropdown(false)` without an icon stays in the menu. A
  disabled action stays focusable and its reason is read; it is inert (neither its modal nor its confirmation opens),
  a disabled `DropdownAction` is one disabled entry of the menu. `setModal()` opens its `<dialog>` with `commandfor`:
  the template of the modal receives `action`, `id`, `params`, `line` and `view`, and `action.resource` is bound to the
  resource of its row (use the variable `id`, the one of the `commandfor`, rather than rebuilding it from `action.id`).
  `setConfirmModal()` opens the dialog `crudit-confirm`, whose question names the row.
  **`setTemplate()` on an item action has no effect any more**: replace the conditional ones (for instance an action
  shown only in some states) by `setDisplayIf()`. `setCssClass()`: see section 5. The URL is `getUrl()` as is (it was
  `absolute_url()`).
- **Behaviours that change**:
  - the label of a rupture (`ruptGroup1.display`) is shown as text: the HTML is stripped, and `ruptGroup1.cssClass`
    is not used any more;
  - a rupture by date (`setRuptDateFormat()`) needs the DQL function `DATE_FORMAT`, which the bundle does not declare:
    declare it in your project (`beberlei/doctrineextensions`, see [doc/crud.md](doc/crud.md#how-to-group-rows-by-a-date-part-year-month-day));
  - the default way back (list, record and `addBack()`) is labelled `action.back` (not `action.list`): add it to
    the `messages` of your project, like the other default actions; a way back of yours at the label `action.list`
    needs `->setBack()` (see section 5);
  - the field option `view.options.noHeader` is ignored, `field.options.tableCssClass` no longer exists (the
    option `tableCssClass` is removed, the column is aligned by its field: section 7, values of the fields);
  - of `getCssClass()` on the resource, only a tone is kept: `danger`, `warning`, `success` or `info` when the class
    contains the word (`table-danger`, `text-info`…); any other class is lost;
  - the `path` of a total is not a link any more (it never worked: it used the variable of the last row);
  - the name of a row ("Edit *name*") is `__toString()` of the resource when it has one, else the text of its first
    non-empty cell: give `__toString()` to the resources whose first column is a badge, an image or a date;
  - the pager is shown below the table only, no more above (see [The pager](#the-pager-lot-31d)).
- Icons of the actions: a Font Awesome name of 1.x that has an equivalent in the design system is converted
  (`trash-alt`, `pencil`…), an Iconify name (`mdi:pencil`) is used as it is.
- The filters are the bar and the panel of lot 3.1.e (see [Filters](#filters-lot-31e)). The batch actions are back
  with lot 3.1.c (see [Batch actions](#batch-actions-lot-31c)). The sublist has the same table since lot 3.3.c (see
  [The sublist of a record](#the-sublist-of-a-record-lot-33c)).

**Values of the fields** *(lot 3.4.a)*: `field/<type>.html.twig` keep their paths and their variables (`value`,
`view`, `options`, `resource`). The value is in a new block `value`, inside `<span class="crudit-value
crudit-value--<type>">` (a `<div>` for Markdown and rich text): to change a type, extend its template and override the
block (see [doc/crud.md](doc/crud.md#how-a-field-shows-its-value)). The edition in place around it is unchanged until
lot 3.4.b. They had no block in 1.x: an override of a whole template still works, but loses the look below.

| Type | 2.0 |
|---|---|
| all | no Bootstrap nor Font Awesome (`text-end`, `me-3`, `badge`, `progress`, `fa-*`); an empty value (`null`, `''`, an empty collection or JSON) is a dash read as "Not set" (`field/_empty.html.twig`), it was nothing |
| `bool` | the `Boolean` of CruditUiBundle: an icon and Yes or No, written (was a coloured badge); `reverseColors` swaps the tones; `null` is a dash, No with `nullToFalse` |
| `choice` | the **translated label** of the value (1.x showed the value), a backed enum by its value; several values (`multiple`): their labels, separated by commas; new options `tones` (a `Status` by value) and `translationDomain` |
| `integer`, `number`, `currency` | the number alone (was in a `div.text-end.me-3`); the column is aligned by the field (see below); `removeHtml` of `currency` is kept: the value alone, outside the block `value` (an override of the block does not apply to it) |
| `date`, `datetime` | in a `<time datetime="…">` |
| `email`, `telephone`, `url` | a link (`telephone`: `dir="ltr"`, on one line); `url`: without its scheme nor `www.` (its host only in a cell of a list), an icon and "(new tab)" read, `rel="noopener noreferrer"`, a link only for `http(s)`; the user and the password of the address are not shown |
| `color` | the `ColorSwatch` of CruditUiBundle (the code is no longer in capitals) |
| `doctrine_entity` | a collection: its number of elements in a `Badge` (was a pill); a link to the record as in 1.x |
| `json` | a list gives `<ul>`, an object `<dl>`, recursively (was the values side by side); on a line in a cell of a list |
| `markdown`, `ckeditor` | cleaned by `sanitize` (**`ckeditor` was shown as typed**: what the sanitizer does not allow, an `<iframe>`, a `style`, is removed; give your own `SanitizerInterface` to allow more: it cleans Markdown too); the headings of Markdown start at `h4` |
| `progressbar` | a native `<progress>` and its value (was the Bootstrap progress); `min` and `max` are used in the percentage (**it changes** when `min` is not 0 or `max` not 100: 1.x wrote the value followed by %); above `max`, the danger tone as in 1.x, new option `overMax` (`danger` by default, `success`: full, as at `max`); the options `barCssClass` and `progressLabelCssClass` are **removed** (an option that does not exist: delete them) |
| `workflow` | the `Status` of CruditUiBundle, see [Workflows](#workflows-lot-34c) *(lot 3.4.c)* |

- **Alignment of a column**: by its field, `AbstractField::getAlignment()` (`start`, `end`), from the configuration
  `default_*_alignment` (`right`: end, `left` and **`center`: start**, a column is no longer centred). The option
  `tableCssClass` is **removed** (an option that does not exist: delete it), and so is
  `AbstractField::getTableCssClass()`: to align **one column**, give the option
  `alignment` (`start`, `end`) to its field, `Field::new('code', null, ['alignment' => 'end'])`. A field of yours that
  extends `AbstractField` is at the start, override `getAlignment()` to change it for all its columns.
- `TableViewBuilder` takes a `FieldRegistry` as last argument of its constructor: a decoration or an instantiation
  by hand needs it.
- An empty value is tested by `value is crudit_empty` (null, `''`, an empty array or collection): use it in your
  templates of fields.
- In a cell of a list, a long text (textarea, Markdown, rich text, JSON) is clamped to two lines, a web address shows
  its host, a JSON is on a line.
- `FormatField` gives its options to the view (`view.options`), as the other fields.
- `MarkdownField` needs a Markdown library for `twig/markdown-extra`, `league/commonmark` for example (see
  [doc/markdown.md](doc/markdown.md)).

These paths and their main blocks are **kept**, because many projects extend them:
`brick/form/index.html.twig`, `modal/_base_modal.html.twig`, `field/*.html.twig`
(`value`), `filter/type/*` (and `filter/type/_base_filter.html.twig`, blocks `operator` and `input`),
`crud/index.html.twig`. `filter/state/*` is removed (lot 3.1.e).
Their *inner markup* changes (Bootstrap classes removed): check your overrides visually.

The form theme `form/custom_types.html.twig` is renamed `form/theme.html.twig` *(lot 3.2.a)*, see [Forms](#forms-lot-32a).

Renamed or removed blocks: *to be filled lot by lot.*

CSS hooks you may rely on: `crudit-field` (the block of a field on the record) and `crudit-action` are kept; the value
of a field is `crudit-value crudit-value--<type>` *(lot 3.4.a)*. `crudit-flash` is gone
(toasts). Workflow states: `crudit-wf-state-<state>` is **removed**: declare a tone per state in the workflow
configuration (a tone, a hue of the extended palette, or a colour of the project: `--c-<name>-bg` / `--c-<name>-text`
and the rule `.crudit-ui-tone--<name>`), see [Workflows](#workflows-lot-34c). Edit in place `crudit-eip-*`:
renamed, see [Edit in place](#edit-in-place-lot-34b) *(lot 3.4.b)*.

### Forms *(lot 3.2.a)*

The forms of the bricks (`brick/form/index.html.twig`, the forms of the batch actions) **impose the theme of Crudit**,
`@LleCrudit/form/theme.html.twig`, built on the one of CruditUiBundle (`@LleCruditUi/form/theme.html.twig`, on
`form_div_layout`, see its `docs/forms.md`), **whatever the layout of `twig.form_themes`** (`bootstrap_5_layout`…): `{% form_theme form with crudit_form_themes() only %}`.
The layouts of Symfony in your `twig.form_themes` (`form_div_layout`, `form_table_layout`, `bootstrap_3|4|5[_horizontal]_layout`, `foundation_5|6_layout`, `tailwind_2_layout`, by name) are left out; your other global themes are kept, so the
widgets of Vich and of other bundles, and the blocks of your own types, still work. The theme of Crudit comes last (its blocks win).

- **Your own forms**, outside the bricks, keep your global theme for the Symfony types (the theme of Crudit is still
  added to `twig.form.resources`, before yours). **The Crudit types are rendered with the markup of CruditUiBundle in
  every form**, yours included: the row of the telephone (`crudit_telephone_row`: `crudit-ui-field`,
  `crudit-ui-field__label-row` instead of `mb-3`) and the help of a label (`tooltip`: the `Toggletip` of
  CruditUiBundle). To keep the 1.x rendering in a form of yours, redefine the block (`crudit_telephone_row`) in your
  theme.

- **A form sent with errors is answered by a 422** (`Unprocessable Entity`), not a 200 any more, as Symfony does for
  its own forms: Turbo only shows a form response that is a redirect or an error, so with a 200 the page did not
  change and the errors were not visible. The page is the same, with its errors; nothing to do without Turbo. **A test of
  yours that expects a 200 after an invalid form must expect a 422** (`assertResponseStatusCodeSame(422)`), and a
  `fetch` of yours that sends one of these forms must read a 422 as "shown with errors".
- **Labels above** the inputs, pointing to them; no floating label (`form-floating`) any more. The help and the error
  are attached to the input (`aria-describedby`: `<id>_help`, then `<id>_error`), an error sets `aria-invalid` and has
  an icon. A required field has a star, explained above the form ("The fields marked with an asterisk (*) are
  required", key `crudit.form.required_legend`), shown when a field shown has a star (the fields of a sub-form laid out
  field by field are looked at, not the sub-form itself).
- **Widths**: a grid of at most 4 fields per line, fewer when the room is short (13rem per column at least), one on a
  phone. The class of a field (`attr.class`, `col-md-6`…) **no longer sets its width**: it goes on the input; give the
  option **`span`** to the field instead, `1` (default), `2`, `3` or `'full'` (the whole line). A Bootstrap column
  class (`col`, `col-6`, `col-auto`, `col-md`, `col-md-6`…) on a field of a form shown by Crudit triggers a deprecation
  (a form of the project with its own theme is not concerned).

  ```php
  $builder->add('designation', null, ['span' => 2]);
  $builder->add('notes', TextareaType::class, ['span' => 'full']);
  ```
- **Columns**: `lle_crudit.form_columns` for the project (see [Configuration](#6-configuration)),
  `CrudConfigInterface::getFormColumns(): int` for one CRUD (it replaces `getCssClassColumnsForm()`: a CRUD that still
  overrides `getCssClassColumnsForm()` throws a `CruditException` when the container is built, at the first page in
  dev or at the `cache:clear` of a deployment, naming every such CRUD; it would be laid out with the default otherwise), `FormConfig::setColumns(1..4)` for one form, the option `columns` of a `GroupType` for one
  section. The most precise wins: section, form, CRUD, project. Each is 1 to 4: a `getFormColumns()` that returns
  another number throws a `CruditException` when the form is shown.

  ```php
  public function getFormColumns(): int
  {
      return 2;
  }
  ```
- **Sections** (`GroupType`): a `fieldset` named by its title (`<legend>` with a `<h2>`, a `<h3>` under the title of
  the form), in a card, the fields after it up to the next section on a grid. New options `description` (a text under
  the title) and `columns`. The title and the description are translated in the `translation_domain` of the section,
  as a label (they were always in `messages`). A section is always on the whole width: its `attr.class` is kept on the
  fieldset, but `fieldset_class` (a column class) is gone, and the option `span` is refused.
- **A sub-form** (a compound field of the form type: an address in a form…) is still laid out field by field on the
  grid; its own errors (a constraint on the object, `error_bubbling: false`) are now shown, on a line above its
  fields. Its option `span` has no effect (its fields have one each): given, it throws a `CruditException` when the
  form is shown. The other compound fields (choices shown as boxes, repeated, dates in three lists) are a `fieldset`
  named by its `legend`.
- A **switch**: the option **`switch`** of a `CheckboxType` (a native checkbox with `role="switch"`, its state written
  Yes / No, in the primary colour); `attr: {role: 'switch'}` works too. **A boolean of an entity guessed by Crudit is
  now a switch** (it was a checkbox): give `switch: false` to the field to keep the checkbox *(lot 3.2.b)*. The
  `role="switch"` is set by the theme of Crudit only: a form of the project drawn with another theme (Bootstrap) keeps
  a checkbox, told as a checkbox.

  ```php
  $builder->add('active');                          // a switch
  $builder->add('newsletter', null, ['switch' => false]); // a checkbox, as in the 1.x
  ```
- **Help of a field** (`tooltip`, `tooltip_html`, `tooltip_template`): a button ⓘ next to the label that opens it
  (`Toggletip` of CruditUiBundle, a popover), reachable on a touch screen, named "Help on the field …" (key
  `crudit.form.help_on`). It opens on the hover and the keyboard focus, and a click keeps it open, with the controller
  `toggletip` of CruditUiBundle: **enable it** in `assets/controllers.json` (`"toggletip": {"enabled": true, "fetch":
  "eager"}` under `@2lenet/crudit-ui-bundle`), without it the click alone opens it. `tooltip_position` is deprecated,
  without effect. `brick/form/_tooltip.html.twig` keeps its variable `field`. `tooltip` is translated in the
  `translation_domain` of the field, as its label (it was always in `messages`). **`tooltip_html` is now cleaned** by the
  filter `sanitize` (HtmlSanitizer, the short list of [the rich text editor](#the-rich-text-editor-lot-32e): an existing
  `tooltip_html` loses its classes, tables and images), as Bootstrap did for its tooltip.
- `brick/form/index.html.twig` keeps its blocks `form_title` and `form_buttons`, and the option `horizontalForm` (the
  fields side by side, the buttons at the end of the line). Its markup changes: no `card`, `row`, `col-*`,
  `form-floating`, `px-2`; the title is no longer followed by a `<hr>`; the buttons are those of CruditUiBundle,
  "Cancel" is secondary (it was red). As in the 1.x, `autocomplete="off"` on the form and `autocomplete="new-password"`
  on each input typed in keep the autofill of the browser away (the data of another person); a field that wants it
  sets its own (`attr: {autocomplete: 'email'}`). Since lot 3.2.b, `new-password` is no longer put on a checkbox, a
  list, a colour or a compound field, where it meant nothing.
- **Behaviours of the form** *(lot 3.2.d)*, from CruditUiBundle (`Form:Actions`, `Form:ErrorSummary`, `ui_form_attr()`):
  - the buttons are in a **sticky bar** under the form, outside the `<form>` (linked to it by the attribute `form`):
    Cancel (a link), **"Save and create a new item"** and Save (the one primary button). The block `form_buttons`
    stays, but its content is now outside the `<form>`: **a project that overrides it must give its buttons
    `form="{{ form_id }}"`, or they submit nothing, with no error at all**. `FormConfig::setSticky(false)` puts the bar in the page; a form added under a sublist
    (`horizontalForm`) keeps its buttons at the end of the line, in the form;
  - **"Save and create a new item"** (`crudit_save_and_new`): offered when a record is created, not when it is modified
    (`FormConfig::setSaveAndNew(true|false)` changes it); it redirects to the creation page of the CRUD with the query of
    the request, **not** to `successRedirectPath` (the project wanted that path for Save). Never offered without the
    page `NEW` of the CRUD, nor without the right `ROLE_<NAME>_NEW`. Text: `crudit.action.save_and_new`, or
    `FormConfig::setSaveAndNewLabel()`;
  - the errors are in **one summary at the top** of the form (`crudit_form_errors(form)`, `FormErrorSummaryBuilder`):
    one entry per message, a link to the field (a language tab or a collection line is shown first). **There is no
    longer a toast of error** when the form is sent back: the summary has the focus and is read by the screen reader.
    `FormConfig::setFlashMessageError()` is now the **title** of the summary, translated as the toast was (a key
    starting with `crudit.` in the domain of the bundle, any other in the default domain of the project); a project
    with a template of its own for the form, `setTemplate()`, keeps the toast;
  - the form **warns when leaving with unsaved changes** (a dialog for the links of the application, the native warning
    for closing the tab) and the **browser checks the HTML attributes** of the fields (`required`, `type`, `min`, `max`,
    `minlength`, `pattern`…) before sending, with the messages of the bundle in the language of the page; the server
    keeps the last word. `FormConfig::setClientValidation(false)` for a form that must always go to the server;
    `FormConfig::setSubject()` names the record in the dialog (by default its `__toString()`). With
    `setClientValidation(false)` the `<form>` keeps `novalidate` (written by `ui_form_attr()`, which replaces the one that
    was in the template): the browser does not check either, only the server does;
  - **Cancel of a form in a tab** of a record (`getTabs()`) no longer goes back to `back_url`: it shows the record on
    that tab (`?tab=<tab>`). `FormConfig::setCancelPath()` still wins;
  - the entries of the summary are written `<label>: <message>` by the translation `crudit.form.error_entry` (a space
    before the colon in French): a project that translates the bundle in another language adds it;
  - `FormFactory` takes the `AuthorizationCheckerInterface` as a last argument, **optional**: a project that extends it
    must pass it on from its constructor. Without it, "Save and create a new item" is offered with no check of the
    right `ROLE_<NAME>_NEW` (the page `NEW` stays protected: the user would get a 403);
  - **enable the four Stimulus controllers** of CruditUiBundle in `assets/controllers.json` (the Flex recipe does it for a
    new project; an existing one adds them by hand, as `enabled: true, fetch: eager`): `form-actions`, `error-summary`,
    `form-guard` and `form-validate`. Without them the bar, the summary and the guard are in the page but inert, and the
    browser shows its own messages. Under Turbo Drive nothing else is needed (a form sent back by a 422 is replayed).
- CSS hooks: `crudit-form`, `crudit-form__legend`, `crudit-form__actions`, `crudit-form-section`, `crudit-form-grid`,
  `crudit-form-field--span-2`, `crudit-form-field--span-3`, `crudit-form-field--span-full`; the classes of the inputs
  are those of CruditUiBundle (`crudit-ui-field`, `crudit-ui-label`, `crudit-ui-input`…).
- **Base types** *(lot 3.2.b)*, from the theme of CruditUiBundle (its `docs/forms.md`):
  - the **keyboard of a phone** (`inputmode`) follows the kind of the value: `numeric` for an integer with `attr.min`
    at 0 or more (without it, the keyboard of `type="number"`, which has the minus key on iOS), `decimal` for a
    number, an amount or a percentage; an e-mail, a phone, a URL have their keyboard from their type; no spell check
    on an e-mail address. A number, an amount stay typed as text (Symfony reads the point and the comma). The
    keyboard `decimal` of iOS has no minus key: `attr: {inputmode: 'text'}` for a value that may be negative. The
    number filters keep the keyboard of `type="number"` (a negative bound can be typed);
  - **Latin digits** in a number, an amount, a percentage (and an integer with `grouping`), whatever the language: in
    `ar_SA` or `fa`, Symfony wrote `١٬٢٣٤٫٥` and refused `1234.5` (`LatinDigitsExtension`: the locale of the request
    with `@numbers=latn`, as the values shown since lot 1.4). A number typed in Arabic or Persian digits is refused. In
    such a language, the view transformers of these types are replaced: a project type built on them adds its own in
    its `buildForm()`;
  - a **counter of characters** under a long text with `attr.maxlength` ("27 / 80 characters", attached to the input,
    the characters left told to screen readers near the limit): controller `char-count` of CruditUiBundle. A text on
    one line has it with the option `counter: true` (not by default: Symfony puts the length of the column of a string
    in `maxlength`); `counter: false` takes it away;
  - **short choices with one answer** as a segmented control: the option **`segmented`** of a `ChoiceType` with
    `expanded` and without `multiple` (else an `InvalidOptionsException`);
  - a **colour**: the native picker and its code next to it (controller `color-code` of CruditUiBundle); the style
    `form-control-color` of `sb-admin` is gone;
  - a **date or a time in lists** (`widget: 'choice'`): the lists on one line;
  - the **calendar of a date no longer opens on the focus** (`sb-admin/js/input_date.js`, `showPicker()`, removed: it
    got in the way of the keyboard and sometimes threw an error): it opens with its button, or the keyboard of the
    browser;
  - the **format helpers** of the 1.x keep their classes (`crudit-upper-format`, `crudit-lower-format`,
    `crudit-email-format`, `crudit-ip-format`), now the controller `input-format` of Crudit (`sb-admin/js/input_format.js`
    removed): **the value is changed once the field is left**, not while typing (an e-mail address was put in small
    letters at each key; capitals and small letters are still shown while typing); a wrong e-mail or IP address gets
    `aria-invalid` and the border of an error, instead of `is-invalid` / `is-valid` of Bootstrap; an error of the
    server on the field (a value already used) keeps its `aria-invalid` until the form is sent again. The point of an
    IP address is still added while typing at the end, once a byte is 26 or more or has 3 digits as in the 1.x; a point
    typed just after it is ignored;
  - the **telephone** (`TelephoneType`): the calling code and the number on one line, in a `crudit-ui-input-group`,
    one focus ring around both, both attached to the help and the error of the field; no `input-group`, `form-select`,
    `is-invalid` any more. `sb-admin/js/telephone.js` and `sb-admin/css/components/forms/_telephone.scss` are removed
    (the controller `telephone` does the work since lot 2.1.0). Its PHP is unchanged.
  - **Enable the controllers** in `assets/controllers.json`: `char-count` and `color-code` under
    `@2lenet/crudit-ui-bundle`, `input-format` under `@2lenet/crudit-bundle` (`{"enabled": true, "fetch": "eager"}`).
    Without them the counter shows the length when the page is loaded, the code of a colour its first value, and the
    format helpers do nothing.
- **Lists with search** *(lot 3.2.c)*: Tom Select is replaced by the list with search of CruditUiBundle (an ARIA
  combobox, docs/forms.md of CruditUiBundle): the choices made as tokens in the field, each with a button that removes
  it, the arrows, Enter and Escape, the choices filtered as you type, accents left aside.
  - `AutocompleteType`: same options (`class`, `multiple`, `route`, `url`), same route `autocomplete` of the CRUD
    (`?q=&offset=&limit=`, 20 at a time, the next ones at the end of the list, the first ones when the list opens),
    same value (the ids joined by a comma). The hidden input `<id>_items` and the classes `entity-select`,
    `form-control` are gone.
  - A **choice with several answers** shown as a list (`multiple`, not `expanded`) is a list with search; **a choice
    with one answer is a native `<select>`** (it was a Tom Select with a search). The option **`combobox`** of a
    `ChoiceType` (an `EntityType` too) changes it: `true` for a long list with one answer, `false` for a native list.
  - **`disable_tom_select` is removed** (an "option does not exist" error): use `combobox: false`. The class
    `choice-tom-select` is no longer set.
  - The Twig function **`entity_id_to_tomselect`** is removed (it gave `{id, text}` to Tom Select): a list written by
    hand includes `@LleCruditUi/form/_combobox.html.twig`, which takes the choices made as `{value, label}`.
  - The route `autocomplete` no longer calls `urldecode()` on `q`: the text is received as typed (a `+` or a `%` is
    kept). Your own `autocompleteQuery()` gets the same text as `autocompleteCountQuery()`.
  - Enable the controller **`combobox`** in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`
    (`{"enabled": true, "fetch": "lazy"}`: loaded on the pages that have one). JavaScript is needed to change a choice.
  - Your styles of `.ts-control`, `.ts-dropdown`, `.entity-select` or `.choice-tom-select` no longer apply: the classes
    are `crudit-ui-combobox__*`.
- **Translated field** (`GedmoTranslatableType`) *(lot 3.2.c)*: the tabs of CruditUiBundle (ARIA tabs pattern, arrows,
  Home, End), one per enabled locale, **the default locale first and shown first** when it is enabled (it was the
  locale of the page; a default locale not enabled is not added, the locales stay as given);
  the tab of a locale in error is shown first after a form sent. The tab says the state of its locale: "English ·
  empty", "Deutsch · error". The label of the field points to the input of the default locale; each input has its
  `lang` and a hidden label "*Label* (*locale*)"; the help (by default on a required field, "Data is always required
  for the following language: …", the language named in the language of the page as the tabs, no more in its own;
  once instead of in each tab) and the error of the field are attached to every input;
  the errors of a locale stay in its panel. The saving (`GedmoTranslatableFieldManager`) is unchanged.
  - **A required field must be filled in the default locale, checked by the server** (`NotBlank` on its input,
    "Enter a value in English: this language is required."). In the 1.x, `required` only set the attribute of the
    input, and the forms of Crudit are sent with `novalidate`: an empty value was saved. Set `required: false` on a
    field that may stay empty. When the default locale is not enabled, the first locale is the required one. The type
    adds the `NotBlank`: no need to put one on the property too, or the message is shown twice.
  - New option **`fields_options`**: options given to the input of each locale (`attr.maxlength`, `constraints`…);
    `label`, `required` and `attr.lang` are set by the type.
  - **An error of the field itself is shown under it** (`error_bubbling: false`), no more at the top of the form: a
    constraint given in `constraints` of the field (not of a locale), as for any field of the theme.
  - The class `gedmo-translatable` (its default `attr`), the variable `currentlocale` and the template
    `@LleCrudit/form/_gedmo_translatable_widget.html.twig` (Bootstrap tabs, `nav-tabs`, `form-floating`) are removed:
    the blocks are `crudit_gedmo_translatable_row` and `crudit_gedmo_translatable_widget` of the theme, which include
    `@LleCruditUi/form/_translatable.html.twig`.
  - Enable the controller **`translatable`** in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`
    (`{"enabled": true, "fetch": "lazy"}`): it updates " · empty" while typing. The tabs need the controller `tabs`.
- **Cron expression** (`CronExpressionType`) *(lot 3.2.c)*: **its value is sent at last**. The 1.x showed a web
  component loaded from unpkg.com, without a name nor the value: the field sent nothing, the value of the entity was
  never shown nor changed. It is now the widget of CruditUiBundle (as the mockup): a frequency (None, Every day, Every
  week, Every month, Custom; no None on a required field), the days, the day of the month (1 to 28), the time, then a
  sentence ("Every Monday and Thursday at 8:30 AM") and the expression, written in the text input, which is what is
  sent. An expression the widget cannot show (`*/15 6-20 * * 1-5`, `@daily`, `0 18 L * *`: the last day of the month
  is not standard cron, the widget does not offer it) is opened in Custom, a text input, and kept as it is. Without
  JavaScript, the text input alone.
  - **The expression is checked by the server** (new constraint `Lle\CruditBundle\Validator\CronExpression`, with the
    new dependency **`dragonmantank/cron-expression`**; `symfony/validator` is now required too): an invalid
    expression is refused with "This cron expression is not valid…". An empty value passes. The type always adds the
    constraint: do not put it on the property too, or the message is shown twice.
  - **Not required by default** (`required: false`, as `GedmoTranslatableType`; it was `true`, from `TextType`, without
    any effect since the field sent nothing). **With `required: true`, the server refuses an empty value** (`NotBlank`
    added) and the widget has no None. Set `required: true` on a field that must have a recurrence. Added without
    `required` (`->add('cron')`), the field is required when the guesser reads a column not nullable. The type adds
    the `NotBlank`: no need to put one on the property too, or the message is shown twice.
  - The field has **a label of its own**, in a fieldset named by its legend (`label: false` by default in the 1.x, and
    from the guesser of a property `cron` or `cronExpression`): give `label: false` to keep none.
  - The template `@LleCrudit/form/_cron_expression_widget.html.twig`, the script and stylesheet of unpkg.com and
    `sb-admin/css/components/_cron-expression-input.scss` are removed: the blocks are `crudit_cron_expression_row` and
    `crudit_cron_expression_widget` of the theme, which include `@LleCruditUi/form/_cron.html.twig`.
  - Enable the controller **`cron`** in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`
    (`{"enabled": true, "fetch": "lazy"}`).
- **Collections** *(lot 3.2.c)*: a `CollectionType` is rendered by CruditUiBundle (docs/forms.md, "Collection"): a list
  of lines, each named ("Line 2") and numbered, each field saying its line to screen readers ("Quantity, Line 2"); on a
  wide screen the fields of a line side by side, their labels on the first line only. The buttons are named after the
  line: "Add" (`allow_add`), "Remove: Line 2" (`allow_delete`); the focus is moved after each action and the change is
  told to screen readers. The card, the `<hr>`, the classes `crudit-collection-add` and `crudit-collection-ignore` and
  the button with a bin of `sb-admin/js/form_collection.js` (removed) are gone.
  - New option **`sortable`**: the name of the field of the position of a line, a `HiddenType` of the entry type (else
    an `InvalidConfigurationException`). The lines get the buttons "Move up" and "Move down", and 1, 2, 3… are written
    in this field each time the lines change. **The order is kept only if your entity reads its lines in this order**:
    `#[ORM\OrderBy(['position' => 'ASC'])]` on the relation.

    ```php
    $builder->add('lines', CollectionType::class, [
        'entry_type' => InvoiceLineType::class, // with ->add('position', HiddenType::class)
        'allow_add' => true,
        'allow_delete' => true,
        'by_reference' => false,
        'sortable' => 'position',
        'entry_label' => 'invoice.line', // "Line %index%" in the domain of the field
    ]);
    ```

  - New option **`entry_label`**: the name of a line, with `%index%` ("Piece %index%"), translated in the domain of the
    field; "Line %index%" by default.
  - A line added takes the index after the greatest one: the names of the fields stay unique after a removal.
  - Your own `collection_widget` (a theme of the project) still wins; a script that clicked `.crudit-collection-add`
    clicks `.crudit-ui-collection__add`.
- **Files** *(lot 3.2.c)*: a file of VichUploaderBundle (`VichFileType`, `VichImageType`, the `FileType` of Crudit) and a
  `FileType` of Symfony are rendered by CruditUiBundle (docs/forms.md, "File"): a drop zone covered by the true input (a
  click opens the picker, a file dropped is chosen), the file chosen listed with its size and a preview for an image, a
  button to remove it. The file already sent: its name (the original name when the mapping keeps it, `originalName`),
  its size (when the mapping keeps it, `size`), a preview for an image (`VichImageType`, the `FileType` of Crudit; not
  `VichFileType`, whose public uri may not be served), a link "Download", and, with `allow_delete`, a
  button "Delete *name*" that checks the checkbox `delete` of Vich, hidden (a button "Cancel the deletion" puts it
  back). The label of the field points to the input.
  - The theme of Crudit now renders the blocks `vich_file_widget` and `vich_image_widget`: the markup of Vich (`.vich-file`,
    `.vich-image`, the checkbox "Delete" shown) no longer appears in a form of Crudit. `form/_file_widget.html.twig` and
    `sb-admin/css/components/forms/_input-file.scss` are removed (with the variables `$input-file-image-preview-maxheight`,
    `$input-file-checkbox-margin`).
  - Several files in one field (the mockup) are not done: one file per field, as Vich.
  - The option `delete_label` of Vich is no longer used: the buttons "Delete *name*" and "Cancel the deletion" come
    from the translations of CruditUiBundle (`crudit_ui.file.delete`, `crudit_ui.file.cancel_delete`, domain
    `LleCruditUiBundle`); override these keys instead.
  - The option `download_label` of Vich is no longer used either: the link "Download *name*" comes from
    `crudit_ui.file.download` (domain `LleCruditUiBundle`); override this key instead.
  - The `FileType` of Crudit generates `download_route` and `image_route` with the id of the entity that holds the file
    (its Doctrine identifier, whatever its name: `id`, `uuid`, `code`…; the property `id` of an object that Doctrine
    does not manage), no longer with the `id` of the request: the same value for a field of the entity of
    the page, the id of the line for a file in a line of a collection (each line its own file; before, every line
    pointed to the file of the page), of the object for a sub-form. Without id (a line not saved yet, a composite
    identifier), no link from these routes: with `download_route`, no link Download, never the public uri of the
    storage. Its constructor no longer takes the `RequestStack` and takes the `ManagerRegistry` of Doctrine, before
    the `PropertyAccessorInterface` (if you extended it). Its variable `filename`
    comes from the stored name of the mapping, no longer from the uri of the storage.
- **Enable the controllers** `collection` and `file-drop` in `@2lenet/crudit-ui-bundle` of your
  `assets/controllers.json` (`{"enabled": true, "fetch": "lazy"}`). Without them the lines and the file are shown and
  sent, the buttons do nothing.

### Batch actions *(lot 3.1.c)*

The actions declared with `setIsBatch()` are back (they were not shown between lots 3.1.b and 3.1.c): a box on each row
and in the header, and a bar stuck at the bottom of the screen (`LleCruditUi:SelectionBar`) that says "3 rows selected"
(read aloud by screen readers), offers "Select all N results" when the whole page is checked and the list has more
results, and has a "Deselect all" button.

- **Enable the controller** `selection-bar` in your `assets/controllers.json`, in `@2lenet/crudit-ui-bundle`
  (`"selection-bar": {"enabled": true, "fetch": "eager"}`), then `bin/console cache:clear` (AssetMapper) or rebuild
  (Encore). Without it, the boxes are shown but the bar never appears. The Flex recipe of 2.0 adds it.
- **The contract of the 1.x is kept**: an action receives `ids` (separated by commas) and `all_page` (`1` when "all the
  results" is chosen, else `0`). A plain action gets them in its address (`?ids=1,2,3&all_page=0`); an action with
  `setForm()` opens the form in a dialog, its fields `ids` and `all_page` filled when it is sent; `setConfirmModal()`
  asks for confirmation in a dialog that names the action.
- **Actions with `setModal()`** (free content) now receive the selection too, which they did not in 1.x. When the dialog
  opens, the bar fills in it the fields marked `data-selection-field="ids"` and `data-selection-field="all_page"`, the
  links marked `data-selection-link` (in their address), and sets `data-ids` and `data-all-page` on the `<dialog>`; the
  event `crudit-ui:selection` (`detail.ids`, `detail.allPage`) is for a script of yours:

  ```twig
  <form method="post" action="{{ path(action.path.route, params) }}">
      <input type="hidden" name="ids" data-selection-field="ids">
      <input type="hidden" name="all_page" data-selection-field="all_page">
      …
  </form>
  ```
- **The selection follows the pager only**: checked rows stay checked when the user goes to another page, so she can select
  on several pages. A sort, a filter, a reload, a return to the list or running an action start from an empty selection
  (acting on rows the user no longer sees is dangerous). "All the results" is kept the same way. The pager must
  change only the page parameter (`page` or `<list>_offset`).
- **Template of an action** (`setTemplate()`): it is supported again, with a new role. In 1.x it was the markup of the
  action in the dropdown of the batch actions; it is now **the button of the bar, in its place**. Variables: `action`,
  `params`, `form`, `view`, `list`, `item` (the data of the action) and `dialog` (the id of its dialog). To open the
  dialog of a form, a modal or a confirmation, use `commandfor="{{ dialog }}" command="show-modal"` on a `<button>`; for a
  link that carries the selection, `data-action="click->2lenet--crudit-ui-bundle--selection-bar#fill"`.
- **Icon only** (`setHideLabel(true)` with an icon): the bar shows the icon, and the label stays for the screen readers.
  `setCssClass()` has no effect on a batch action any more (`setVariant()`).
- **Free modal** (`setModal()`): its **id** is `modal_<id of the action>`, the same form as the modals of the lines. The id of an action is generated
  (not stable, not predictable): do not target `#modal_xxx` by hand, use the button of the action (`commandfor`). The dialogs
  of the forms and confirmations, `batch-<view>-<n>`, are new. The template of the modal sees `action`, `id`,
  `params` and now `view`, `list` and `item`, but **not the rest of the context of the page** (it did in 1.x): pass what
  it needs through the view or the action.
- **The form of an action** is sent to `item.url`, the address of the action **with its parameters** (`Path::new(route,
  params)`, or `setUrl()`); 1.x sent it to `path(route)` without parameters.
- **A big selection** (the pager keeps it from a page to the other) makes a long address for an action that is a link:
  for such an action (an export of thousands of rows…), prefer an action with a form (`setForm()`) or a modal with a
  `<form method="post">`.
- **Removed**: the translations `crudit.action.batch`, `crudit.text.current_page` and `crudit.text.all_page`.
- New controller `input-format` (the format helpers of the 1.x, lot 3.2.b) in `@2lenet/crudit-bundle`, and
  `char-count`, `color-code` (counter of characters, code of a colour) in `@2lenet/crudit-ui-bundle`. **Removed**
  (and their imports in `app.js` and `app.scss`): `assets/sb-admin/js/input_date.js`, `input_format.js`,
  `telephone.js`, `css/components/forms/_telephone.scss`, `_input-color.scss`, see [Forms](#forms-lot-32a).
- **Removed**: `assets/sb-admin/js/batch_actions.js` (and its import in `app.js`), `list_items/actions/_batch_action.html.twig`
  and `_batch_actions.html.twig`. The block of the batch actions is `list_items/_batch.html.twig`: override it to change
  the buttons.
- **Id of the table**: the `<table>` of a list has now the id `<view id>_table` (it had the one of the view, which the
  wrapper of the brick already has: an id must be unique). Update a CSS or JS of yours that targeted it.

### Filters *(lot 3.1.e)*

The filters of a list are the `Filter:Bar` of CruditUiBundle: the main filters in a bar above the list, the others in a
panel (in the page from 768 px, a side panel on a phone), the active ones as chips you can remove one by one. **The
`FilterType`, `FilterSet` and `FilterState` classes and the names of the request parameters are unchanged**
(`filter_<set>_<filter>_op`, `_value`, `_to`, `<set>_filter`, `<set>_reset`): the links to a filtered list
(`crudit_route_filtered_link()`, `FilteredLink`) keep working.

- **Main filters**: `$filter->setPrimary(true)` puts a filter in the bar, applied at once. **None is main by default**: a
  list that sets none shows only the button "Filters" and the chips. Below 1024 px the main filters move into the panel.
- **The state stays in the session** (`crudit_filters`, as in 1.x): a user who opens a record and comes back finds the list
  filtered and sorted as it was. The form is a GET, the filters are in the address too.
- **A filter with no value is emptied**: a filter sends its condition (`<name>_op`) even when empty, and `FilterState` treats an
  `_op` with no `_value` as an empty filter (a list with no box checked sends nothing).
- **`FilterState` is stricter**: a condition that is not in `getOperators()` of the filter (your own types included) is
  refused with its value; a value that is not a string or a list of strings is ignored; a value is cut to 1000 characters; **a list of
  more than 500 values is ignored altogether** (the filter keeps its previous value). A list of values (`<name>_value[]`) is stored joined with commas, as before.
- **Hidden filters** (`setHidden(true)`) show nowhere (neither in the bar, the panel nor as a chip) and keep filtering.
- **Choice, workflow and entity filters are lists with search** (the list of the forms, lot 3.2.c: the choices made as
  tokens, the others filtered in the page as the user types; the controller `combobox` must be enabled, see "Lists with
  search"). Its hidden `<select multiple>` sends `<name>_value[]`, as before. A `ChoiceFilterType` always takes several
  values, `multiple` or not (the condition "is one of" takes one value or several; `setMultiple()` is kept and changes
  nothing). The labels of a workflow's states are translated in the translation domain of the list, else in the default one.
- **Boolean filter: no condition** (All / Yes / No say it all; the bar shows no condition button). **"Not equal" is
  removed** from `BooleanFilterType::getOperators()`: a link that sends `_op=neq` is refused, as any unknown condition.
  "Not equal to All", which the 1.x used to find an empty value (`IS NULL`), is gone with it: for a nullable
  boolean, give the list a filter type of your own (or a `ChoiceFilterType` on a value of your own). A saved filter
  ("My filters", lot 3.1.f) made with `neq` on a boolean loses that criterion when it is applied: save it again.
- **A condition a filter does not have is ignored, wherever it comes from**: a session of the 1.x still open after the
  deployment (a boolean with `neq`), a `getDefault()` of the project, a saved set. The filter is then not applied and has no
  chip (`AbstractFilterType::setData()` keeps no data; `hasUnknownOperator()` says it), and a warning names the filter and
  the condition in the log (`The filter "…" of "…" is ignored`). A `getDefault()` with a condition missing from
  `getOperators()` must be corrected. A filter type without operators (`getOperators()` empty) takes any.
- **Entity filter**: the list holds the first **200** entities **by identifier**, sorted by label in PHP (`__toString()`, else
  `#id`), plus the ones already chosen (loaded in one query); its list with search looks among them, in the page, with no
  request. If your entity has more, give the filter a `ChoiceFilterType` with your own choices. **It no longer goes through
  `dataRoute`** (the autocomplete route): a restriction made in the controller of that route (rights, tenant, archived
  entities) no longer applies to the filter. Give it to the type instead with
  `->setChoicesQuery(fn (QueryBuilder $qb, string $alias) => $qb->andWhere($alias . '.archived = false'))`, which restricts
  the 200 and the chosen ones (a Doctrine SQL filter applies as always). At most **500** entities can be chosen
  (`EntityFilterType::MAX_IDS`, 100 in 1.23).
- **DateTime filter**: the bar sends one `datetime-local` in `<name>_value` (`2026-11-05T10:30`) and no `_time`. The filter
  reads the time in the value; `_time` (links and sessions of the 1.x: a date in `value`, the time in `time`) is read only when
  the value has none. A `DateTimeFilterType` of your own that reads `data['time']` must do the same
  (`DateTimeFilterType::dateTime($value, $time)` does it).
- **"Reset" keeps the other parameters** of the page (another list, a tab) and the base URL of the application: it removes
  the filters of its own list only.
- **Your own filter template** (`setTemplate()` on a type, `getTemplate()` of a filter type of your project, or a file in
  `templates/bundles/LleCruditBundle/filter/type/` that replaces `filter/type/<type>_filter.html.twig`; a Twig path of yours that
  shadows the bundle in another way is not seen: use `setTemplate()` then): it is still used, included in the panel (or the bar) with the variables of 1.x
  (`id`, `data`, `filter`, `filtertype`, `view`) and `operators`, `operator`, `value`, `to`, `choices`. **Extend
  `@LleCrudit/filter/type/_base_filter.html.twig` and override its blocks `operator` and `input`**, as before; the markup of the
  block `input` is yours, with no Bootstrap (`form-floating`, `input-group` are no longer styled: use the classes
  `crudit-ui-filter-field__text`, `__segmented`; `__choices` is removed). For a list of choices, include
  `@LleCrudit/filter/type/_choices.html.twig` in your block `input`: the list with search, as the bundle draws it. Keep the
  names of the inputs (`<id>_value`, `<id>_op`, `<id>_to`): the form of the bar sends them. The base template follows the
  condition as a filter of the bundle does (controller `filter-field`): an "is empty" kind of condition hides the block
  `input` behind the label of the condition and **disables its fields**, so that no value is sent with it, and gives them
  back with another condition. Write `disabled` on your own inputs under such a condition (`noValue`) if the page is shown
  with it: the controller changes them only when the user changes the condition.
- **The templates `filter/state/*` are removed** and `getStateTemplate()` is deprecated: the chips are drawn by the bar. A
  file of yours that extends one of them is never rendered.
- `filters.js` is removed *(lot 3.2.c: its Tom Select of the forms is the list with search)*; its filter code (the menu
  of conditions, Enter, the counter of chosen items) and the filter styles of `sb-admin` were gone since lot 3.1.e.
- **Enable the controllers** `filters`, `filter-field` and `filter-period` in `@2lenet/crudit-ui-bundle` of your
  `assets/controllers.json`.
- The filters send the list back to the first page through `<set>_filter`, as before (see [The pager](#the-pager-lot-31d)).
  The saved filters are the next lot: see [Saved filters](#saved-filters-lot-31f).

### Saved filters *(lot 3.1.f)*

New: a signed-in user saves the filters of a list under a name (**"My filters"** next to "Filters", **"Save these filters"** in the
panel) and recalls them in one click. The filters only: not the search, the sort or the columns. The defaults of the filters
(`setDefault()`) are unchanged. **A table to create, a route to import, a controller to enable.**

1. **The table `crudit_saved_filter`.** The entity `Lle\CruditBundle\Entity\SavedFilter` is mapped by the bundle (attributes, the
   default entity manager), so Doctrine finds it: `bin/console doctrine:migrations:diff`, check the migration, then
   `doctrine:migrations:migrate`. For MariaDB, the SQL below is what the mapping gives (with DBAL 3, `diff` also adds the comments
   `(DC2Type:datetime_immutable)`, and another platform has its own SQL: let `diff` write the migration, this is only to read):

   ```sql
   CREATE TABLE crudit_saved_filter (id INT AUTO_INCREMENT NOT NULL, owner VARCHAR(255) NOT NULL, filterset VARCHAR(100) NOT NULL, name VARCHAR(100) NOT NULL, criteria JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX crudit_saved_filter_name (owner, filterset, name), PRIMARY KEY (id));
   ```

   The owner is the **identifier of the user** (`getUserIdentifier()`), a string: no association with the class of your users, so
   the table does not depend on your project. A project that does not want the feature sets `lle_crudit.saved_filters.enabled: false`:
   the entity is not mapped, there is no table to create and nothing is shown. **Write a boolean there**: the mapping is decided while the
   container is built, and the value of an environment variable (`%env(bool:…)%`) is not known yet: the entity is then mapped (and a
   table is wanted by `diff`), the feature is still off at run time.
   **With several entity managers** (`doctrine.orm.entity_managers`), the entity is mapped in your default manager, or in the one named by
   `lle_crudit.saved_filters.entity_manager`: give it if the table must be in another database. **With the feature on and the table missing,
   the lists still work** (no "My filters", a warning in the logs).
2. **Import the routes** of the bundle, as for the [global search](#global-search-lot-22c) (the same file, nothing more if you did):

   ```yaml
   # config/routes/lle_crudit.yaml
   lle_crudit:
       resource: '@LleCruditBundle/Resources/config/routes.yaml'
   ```

   Without the import, "My filters" is not shown (no error). Three routes, all POST with a CSRF token:
   `lle_crudit_saved_filters_save`, `_apply` and `_delete` (`/crudit/filters/{filterset}/saved…`).
3. **Enable the controller** `saved-filters` in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`. Without it the
   button "Save these filters" does nothing.

Behavior to know:

- **Per user**: nothing without a signed-in user (the feature does not exist for an anonymous visitor: the routes answer 404).
  A set of another user is reported as gone, never as forbidden. No sharing between users. The owner is `getUserIdentifier()`, a
  string of 255 characters at most: **a user whose identifier is longer has no "My filters"** (cut, it would be the identifier of
  another). Two firewalls, or two classes of users, that give the same identifier share their sets. During a `switch_user`, the
  sets are those of the user impersonated, as for anything the application keeps for an account.
- **A name is the same name for the database**: a name already taken replaces its set, and "taken" is decided by the collation of
  the column (with `utf8mb4_unicode_ci`, « Été » and « ete » are one name), then by a comparison without regard to the case. The
  button of the panel says « Replace » from the case only. Two saves of one name at the same moment end with one set.
- **`lle_crudit.saved_filters`**: `enabled` (`true`), `max` (**10** sets per user and per list), `max_size` (8192 bytes of criteria),
  `entity_manager` (the manager that maps the table, your default one by default).
- **The list a set belongs to** is the `getId()` of its filter set, the short name of the class by default: two filter sets of the same
  short name (two namespaces) share their sets, as they already share their session. Give them different ids.
- **After a save or a recall** you come back to the same page with its other parameters (a tab, the sublist of a record, another list),
  without the filters' own, as "Reset" does; outside a list, to the home page of the application (its base URL kept).
- **A recalled set replaces all the filters of the list**: a filter that has a default (`setDefault()`) and is not in the set is empty,
  because the set is what was in the panel when it was saved (a default the user had cleared stays cleared). "Reset" brings the
  defaults back. The defaults themselves are unchanged: they apply to a user who has not chosen anything.
- **What is saved**: the filters of the panel as they are (the draft included), through the same checks as the page. A
  `hidden` filter is not saved and keeps its value when a set is recalled (a link of "See also" may have set it); a filter
  you gave a `role` is saved and recalled only for a user granted it; a boolean left on "All" is no criterion. A set with no criterion cannot be saved.
- **A recalled set is checked again**, filter by filter: a filter you removed, a condition the type no longer has or a right
  taken away are left out, without an error; with nothing left, the set is refused and the filters in use stay as they are.
- **A ready-made period is saved by its name**: a set "This month" stays true next month (the dates are worked out again when the
  set is recalled; a period typed by hand stays fixed). The filter type `PeriodeFilterType` gets the key `preset`
  (`setAdditionnalKeys(['to', 'preset'])` in `new()`: add it if your own type calls `setAdditionnalKeys()`); the names are those of
  `Lle\CruditUiBundle\Filter\PeriodPreset`. Your own `periods` given to `Filter:Period` have no name, and are saved as dates.
- **Your own templates**: the bar is `Filter:Bar` with its prop `saved`; a project that overrides `brick/filter/index.html.twig`
  must pass `:saved="bar.saved|default(null)"`.
- **Not in this lot**: a default set ("open this list with my set"), and sharing sets between users.

### The pager *(lot 3.1.d)*

The list has **one pager, below the table** (it had two, above and below, with the same ids twice). It is the component
`LleCruditUi:Pager`, fed by `crudit_pager(view)` (`PagerViewBuilder`): the summary ("1 to 30 of 131 clients"), first,
previous, the numbers (`1 … 5 6 7 … 12`), next, last, and the rows per page.

- **The parameters of the 1.x stay**: `<list>_offset` (the number of the first row) and `<list>_limit`, kept in the
  session. `getNbItems()`, `getChoicesNbItems()` and the sublist's `canModifyNbEntityPerPage` work as before. A `limit` that is
  not among the choices (`getNbItems()` returns 25) is added to them.
- **Links, not buttons**: a page opens in another tab. The current page is not a link (`aria-current="page"`); first and
  previous on the first page, next and last on the last one, are not links (`role="link" aria-disabled="true"`). Below 768 px the pager is
  previous, "2 / 5", next.
- **The rows per page** reload the list as soon as the choice is made (with the keyboard, an arrow key waits for Enter or for the end of the focus), and **go back to the first page**. The form sends
  `<list>_offset=0` itself: the offset is kept in the session, a form without it would read the old page.
- **A page past the last one** (the last row of the last page was deleted, a filter or a bookmarked address leaves fewer
  pages) goes to the **last page**, in the session too. It used to show an empty table with no way back.
- **The label of the summary** ("1 to 30 of 131 clients") comes from the translation `crud.pager.label.<name of the list>`
  (lowercase name, in the translation domain of the list), else from the title of the list (`getTitle('list')`:
  `crud.title.list.<name>`) when it is translated, else from the name of the list. Its first letter is put in lowercase,
  unless the second one is a capital ("PDF received" stays). Many projects translate the title as "List of the clients":
  give the list a `crud.pager.label.<name>` ("clients") so that the summary reads well.
- **An empty list has no pager**: the old one said "No item found" (`crud.pagination.noItem`); the table now shows its
  empty state instead, with the action that creates the first record if the list has one.
- **An offset that is not the first row of a page** (a bookmarked address, `client_offset=30` with `client_limit=50`)
  goes back to the first row of its page (here 0): the summary and the rows agree.
- **New method** `setDatasourceOffset(Request $request, int $offset, ?string $sessionKey = null)` on `CrudConfigInterface` (implemented by
  `AbstractCrudConfig`): replaces the offset kept in the session. A CrudConfig that does not extend `AbstractCrudConfig`, or
  that overrides `getDatasourceParams()` with another session structure, implements it too.
- **Enable the controller** `pager` in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`
  (`"pager": {"enabled": true, "fetch": "eager"}`); without it, changing the rows per page does nothing (the
  button "Apply" only shows when JavaScript is off).
- **Removed**: `list_items/_pager.html.twig` (deleted with lot 3.3.c, the sublist has the same pager), the
  translations `crudit.pagination.*` (lot 3.3.c), the Bootstrap classes `pagination` and `page-item`, the `<select id="items-per-page">` and its
  inline `onchange`. A project that overrode `_pager.html.twig` for the list has to move its change: the pager is in the
  footer of the `Table`, in `list_items/index.html.twig`; there is no block of its own (a block named `footer` inside
  the block `footer` of a component is refused by Symfony UX TwigComponent 3.7).
- **The selection of the table follows the pager** (lot 3.1.c) because the parameter ends with `_offset`.
- **The sublist** (lot 3.3.c) has the same pager, without the choice of the rows per page.

### The export *(lot 3.1.g)*

The action "Export" of the list opens a dialog that is the component `LleCruditUi:ExportDialog` (`modal/_export.html.twig`,
fed by `crudit_export()`, `ExportViewBuilder`): the format as cards (icon, name, a sentence), and what the file holds.

- **All the results**: the file holds every result of the list with the current filters and sort order, not only the
  page shown (it did already; the dialog now says so). **The export of a selection is not offered**: a project that wants
  it makes a batch action of its own.
- **The formats**: `setConfig(['export' => ['csv', 'xls']])` of the action still chooses them, **and their order**. Without
  that key (or with an empty list, or only unknown codes), the dialog offers **the formats of the bundle** (csv, xls, pdf),
  not every exporter: **a project exporter is offered only where the action chooses it**, because it is often written
  for one entity (an XML file of the invoices) and would break on the other lists. **This can break**: a 1.x action
  without the key showed "The export is not configured"; and a project that counted on all its exporters appearing must
  list them (`setConfig(['export' => ['csv', 'xml_sage']])`). The codes that no exporter knows (a typo, a removed
  exporter) are left out of the dialog, and **the controller refuses a format that no button of the list offers to this user** (every action that points to the export counts, whatever its key; a button with `setRole()` counts only for the users who have that role) (before,
  any registered format could be asked with the role `EXPORT`). `Exporter::resolveFormats()` gives the list,
  `Exporter::supports()` tells whether a format has an exporter. The name of a format of the bundle is translated (`crudit.export.format.xls|csv|pdf.label|description`). For
  a format of the project, in this order: the exporter describes itself (new `DescribedExporterInterface`: `getLabel()`,
  `getDescription()`, `getIcon()`; `ExporterInterface` is unchanged), else the translation `export.<format>` of the domain
  of the list (as in 1.x), else the code in capitals.
- **The CSV starts with a UTF-8 byte order mark**, so that Excel reads the accents. `ExportParams::setBom(false)` in
  `getExportParams()` leaves it out (for a program that reads the file).
- **A list or an enumeration is text** in the CSV and Excel files (`vip, north`, the value of the enumeration), no
  longer "Array" with a PHP warning.
- **A message, not an error page**: an unknown format (or one the action does not offer) or an exporter that fails with
  an `ExporterException`. From a link: the flash message `crudit.flash.error.export` on the list. **From the dialog** (the
  request has a `download_token`): a light page with the status 422, whose element `data-crudit-export-error` holds the
  message, shown in the dialog (a redirection would have rendered the whole list in the hidden frame, which also used up
  the flash). The temporary file of an export that fails is deleted.
- **The PDF** is written by `tecnickcom/tc-lib-pdf`, since 1.22: `mpdf/mpdf` is no longer a dependency. A class that
  extends `PdfExporter` must be adapted, see the upgrade note of `doc/export.md`.
- **Values that are not text** in the CSV and Excel files: a Doctrine collection is joined like a list, a date is
  formatted like the dates of the exports (`d/m/Y`, with the time `d/m/Y H:i` when it has one). A boolean is still `1`
  or empty.
- **The download is followed**: the dialog sends a token (`download_token`) and the form goes into a hidden frame, so
  the page never moves. The server answers the file with the cookie `crudit_export=<token>`, and the controller `export` of
  `@2lenet/crudit-ui-bundle` closes the dialog and says "Export done." in a toast. **A page in place of a file** (a 500, a
  403, the login after the session ended, a redirect) is an error shown at once in the dialog, with a second try; a server
  that hangs gives the same error after a minute, and a file that comes late still closes the dialog. **Enable the controller**
  `export` in your `assets/controllers.json` (`"export": {"enabled": true, "fetch": "eager"}`); without it, the form
  still downloads the file (in the page), and nothing else happens.
- **Two things the hidden frame asks of the application.** The file must come with `Content-Disposition: attachment` (the
  export of Crudit does): shown inline, the frame displays it and the dialog says nothing was downloaded. And the page must
  allow `frame-src 'self'` in its Content Security Policy: with `frame-src 'none'` (or a `default-src` without `'self'`)
  every export fails although the server answers well.
- **A project that sends its own file** (its own route behind the dialog) puts the cookie with
  `DownloadCookie::attach($request, $response)`. Do not write it by hand: `Cookie::create()` is **HttpOnly** by default, the
  script then never sees it and every export ends in an error after a minute, the file being downloaded all the same;
  and the script deletes it at the path `/`. The helper checks the token (`[A-Za-z0-9-]{8,64}`, it comes from the
  client and ends in a header).
- **Removed**: the blocks `header`, `body` and `footer` of `modal/_export.html.twig` (it no longer extends
  `_base_modal.html.twig`), the `<select>` and the keys `crudit.modal.export.*` (they stay, unused). A project that overrode
  the template builds its dialog on `LleCruditUi:ExportDialog` (props `id`, `title`, `description`, `action`, `formats`).
  Its path and its variables (`id`, `action`, `view`) are those of 1.x.

### The record *(lot 3.3.a)*

The record (`brick/show_item/index.html.twig`) is rebuilt on the components of CruditUiBundle: no more Bootstrap
card, `dl.row` nor collapse; the label is above the value. See [doc/crud.md](doc/crud.md#the-record-show-brick).

- **The status** (the first workflow field of `getFields(SHOW)`) is beside the title, with its transitions, no longer
  in its section. To keep it there, `isShowStatusInHeader()` returns `false`. The header is the one of `brick/links`:
  a page of the record without a `LinksConfig` (your `getBrickConfigs()`) keeps the status in its section.
- **When the element was created and modified**, by whom (`getCreatedAt()`, `getCreatedBy()`, `getUpdatedAt()`,
  `getUpdatedBy()`), is under the title, no longer at the foot of the record: "Created on 3 Nov 2026, 14:05 by Paul ·
  modified on …" (new keys `crudit.show.created`, `created_by`, `updated`, `updated_by`). It is given to
  `brick/links` (`view.data.meta`), no longer to `brick/show_item` (`view.data.createdAt`… are gone).
- **The colour of the element** (`getCssClass()`) still puts its class on the header and on the record, but a colour
  alone says nothing to whom cannot see it, and the classes of Bootstrap (`bg-danger`, `border-warning`) no longer
  exist. Say it in words with `getShowAlert()`, an `Alert` above the record:

  ```php
  public function getShowAlert(object $resource): ?ShowAlert
  {
      return $resource->isLate() ? ShowAlert::warning('alert.late', ['%count%' => $resource->getDelay()]) : null;
  }
  ```
- **New**, none by default: a subtitle (`getShowSubtitle($resource)`) and the key information, a band of values
  under the header (`getShowHighlights()`, fields).
- **Sections**: a group of `getFields(SHOW)` is a section that folds, its title a button in a `<h2>` (`Disclosure` of
  CruditUiBundle, controller `disclosure`). `getShowNumberFieldGroupsOpened()` is kept, but it counts the groups only
  (it counted the fields of no group too), and a group hidden by the roles still counts (the same sections are open
  whatever the rights of the user). The fields of no group make a card without title. A group whose fields
  are all refused to the user (their role) is not shown (it was an empty card). The title of a section (its key) is
  translated in the domain of the CRUD (`getTranslationDomain()`), else in `messages` as in 1.x. The id of a section
  is `crudit-show-`, the name of the CRUD and its key in ASCII (`Général` of `client` gives `crudit-show-client-general`), `-2` after an id already taken.
- **Columns**: 4 fields per line in a section (`lle_crudit.show_columns`, `getShowColumns()`, and
  `getShowSectionColumns()` for a section), fewer when the room is short, 2 on a phone. A field takes more with its
  option `span` (`1`, `2`, `3`, `full`); a long text (textarea, Markdown, rich text, JSON) takes the whole line.
  The sections are in **2 columns from 1280 px as soon as there are 2** (one column otherwise), side by side in their
  order, those of a line starting at the same height; a section listed by `getShowWideSections()` (its key in
  `getFields(SHOW)`) is alone on its line. `number_cards_per_row` (a Bootstrap `col-md-{12 / n}`) is removed.
- **Removed**: the keys `css_class_columns_show`, `css_class_columns_card` and `number_cards_per_row` (the start
  stops on them: delete them), the methods `getCssClassColumnsShow()`, `getCssClassColumnsCard()` and
  `getNumberCardsPerRow()` of `CrudConfigInterface` (a `CrudConfig` that still overrides one stops the build of the
  container, with the list of them and what to do instead). The options `cssClass` and `cardCssClass`
  of a field and its methods `setCssClass()` and `setCardCssClass()` are **removed** (an option that does not exist,
  a method undefined): delete them, widen a field with its option `span`.
- **Seen only when the page is shown.** The methods of the `CrudConfig` stop the build of the container, but a field
  is built when its page is shown: a removed option of a field (`cssClass`, `cardCssClass`, and from the fields of
  lot 3.4.a `tableCssClass`, `barCssClass`, `progressLabelCssClass`, which go from deprecated to removed in 2.0) or a
  wrong `span` throws an `UndefinedOptionsException` (or `InvalidOptionsException`) on that page only, and
  `setCssClass()` / `setCardCssClass()` on a field is an undefined method. Find them before you deploy:

  ```bash
  grep -rnE "cssClass|cardCssClass|tableCssClass|barCssClass|progressLabelCssClass" src/
  ```

  (the `setCssClass()` of the actions stays: see section 5); PHPStan finds the calls of the removed methods.
- **Kept**: the path of the template and the block `autorefresh`; the id of the record (the id of the element) and
  of each value (`show-<crud>-<id>-<field>`, on its `<dd>`); the class `crudit-field` of a field (with
  `crudit-show-field`); `linkTo()`; the role of a field.
- **An override** of `brick/show_item/index.html.twig` reads `view.data.sections` (each one: `title`, `id`,
  `columns`, `open`, `wide`, `fields`: `view` (a `FieldView`) and `span`), `view.data.highlights`, `view.data.alert`,
  `view.data.section_columns` (1 or 2); `view.data.resource` is still the `ResourceView`, without the status shown in the header.
- **`CrudConfigInterface`** has new methods (`getShowColumns()`, `getShowSectionColumns()`, `getShowWideSections()`,
  `getShowHighlights()`,
  `getShowSubtitle()`, `getShowAlert()`, `isShowStatusInHeader()`): a class that implements it without extending
  `AbstractCrudConfig` has to add them.

### The tabs of a record *(lot 3.3.b)*

The tabs (`getTabs()`, `TabConfig`, `brick/tab/index.html.twig`) are the component `Tabs` of CruditUiBundle, under
the sections of the record: ARIA pattern (`aria-selected`, arrows, Home, End), they wrap on a phone instead of
scrolling, in a section named by a hidden heading "Related information" (new key `crudit.show.tabs`). No more
Bootstrap (`nav-tabs`, `data-bs-toggle="tab"`, `tab-content`, `tab-pane`), and the stylesheet
`sb-admin/css/components/_tab.scss` is removed. See [doc/tabs.md](doc/tabs.md).

- **Enable the controller `tabs`** of `@2lenet/crudit-ui-bundle` in your `assets/controllers.json` (without it, the tab
  chosen by the server is shown, the others cannot be opened).
- **The tab is in the address as `?tab=<id>`**, read by the server and kept up to date when a tab is chosen (without a
  new entry in the history): a reload or a shared link opens the same tab. **`#<id>` is no longer read** (the script
  of sb-admin that did it is no longer loaded): change your links and bookmarks to `?tab=<id>`. The pager and the
  sorting of a sublist keep its tab with `?tab=`; a delete from a sublist goes back to the tab it was in (no more
  `#<entity>s`).
- **The id of a tab** is its label without `tab.` at its start, in lower case ASCII, any other character than a
  letter, a digit, `_` or `-` replaced by `_`, `_2` after an id already taken. `tab.history` is still `history`, but
  **the id changes when the label has a dot, `tab.` elsewhere than at its start, an accent or a space**: `tab.parts.list`
  gave `parts.list`, now `parts_list`; `client.tab.history` gave `client.history`, now `client_tab_history`;
  `tab.Pièces jointes` gave `Pièces jointes`, now `pieces_jointes`. Give your own with `Tab::setId()` or the argument
  `id` of `TabConfig::add()` / `adds()`: letters, digits, `_` and `-` only, not the id of another tab, else an
  `InvalidArgumentException`.
- **The role of a tab is checked by the server** (it was by the template only): the bricks of a tab refused are not
  built, its form is not bound by a POST, its counter not computed. As before, a tab refused is not shown.
- **New, a counter after the label** ("Parts 3"), computed on the record: `Tab::setCount(fn (Client $c) => …)` or the
  argument `count`. `getTabs()` accepts a `Tab` as a value for it (its label, not the key, gives its id and its roles).
  The counter is computed at each display: count without loading a collection (see doc/tabs.md). The badge filled by a script of the sublist is gone:
  since lot 3.3.c, a tab without `setCount()` counts the elements of its first sublist (see
  [The sublist of a record](#the-sublist-of-a-record-lot-33c)).
- **A form in a tab is sent to its tab** (`?tab=<id>` in its action, unless its type gives an `action`): with errors
  (422), it is shown again in its tab. **It comes back to its tab** once saved: when its redirect goes to the record (`getPath(SHOW)` in
  `setSuccessRedirectPath()`, or `getAfterEditPath()`), `?tab=<id>` is added, unless the path gives a `tab`. It came
  back to the first tab.
- **An override** of `brick/tab/index.html.twig` reads `view.config.tabs`: only the tabs granted and shown, each with
  `id`, `label` (not translated), `count` and `views`. The constructor of `TabView` is `(label, id)`: the id is no
  longer computed from the label by `getId()`.
- **`setDisplayIfByRequest()` on a tab is applied** (the fifth argument of `add()` / `adds()`): it was never read in
  1.x, the tab was always shown. Check the conditions you gave to a tab.
- **Not changed**: `getTabs()` (`['tab.x' => brick | bricks]`), the signatures of `TabConfig::add()` / `adds()` /
  `addTab()` (new optional arguments only), the role generated (`ROLE_<CRUD>_TAB_<LABEL>`), `setDisplayIf()`. The counter
  of a tab with a sublist changes with lot 3.3.c (see [The sublist of a record](#the-sublist-of-a-record-lot-33c)).

### The sublist of a record *(lot 3.3.c)*

The sublist (`SublistConfig`, `brick/sublist_items/index.html.twig`) is the `Table` of the list (see
[The list](#7-template-overrides), lot 3.1.b), fed by `crudit_table(view)`: sort, totals, ruptures, actions of the rows,
cards on a phone, the pager below it without the choice of the rows per page. No more Bootstrap card, `table-sm`,
icons of Font Awesome, totals and ruptures made by the template, nor the script of sb-admin. See
[doc/sublist.md](doc/sublist.md).

- **An override** of `brick/sublist_items/index.html.twig` is to be written again on the new template, which has one
  block, `before` (above the table). `list_items/_pager.html.twig` and the translations `crudit.pagination.*` are
  removed. The striped rows of doc/sublist.md (SCSS with the variables of Bootstrap) no longer apply.
- **The ids of the rows and cells stay** `sublist-<name>-<id>[-<field>-<label>]` (`fieldsToUpdate` keeps working).
- **The summary of its pager** ("1 to 4 of 4 invoices") names the elements with `crud.pager.label.<name>` (see
  [The pager](#the-pager-lot-31d)), else the title of the sublist, else the label of its tab.
- **The title** is an `<h3>` (its own, `setTitle()`, else the label of the tab) above the table, with a link and a button.
  An empty sublist says "No items." (`setEmptyText()` for your own); it said nothing.
- **A form of the tab goes under its sublist**: a `FormConfig::setSublist(<fieldname>)` in the same tab as a sublist
  of that fieldname is no longer a brick under the sublist, but behind its button "Add" (closed by default, opened with
  the focus on its first field, "Cancel" or Escape closes it). Once an element is added, the record comes back on the tab, the form
  open (`?tab=<id>&crudit_add=<fieldname>`): `setSuccessRedirectPath($this->getPath(SHOW))` is no longer needed. A
  `setSuccessRedirectPath()` elsewhere still wins. Its title (`setTitle()`) is an `<h4>`. Nothing to change in your
  `getTabs()`.
- **Enable the controller `sublist`** of `@2lenet/crudit-bundle` in your `assets/controllers.json`
  (`"sublist": {"enabled": true, "fetch": "eager"}`): it closes the form and opens it with the button "Add". Without
  it, the form stays open under the sublist, as in 1.x (the button does nothing).
- **New**: `setAddPath(Path|callable, ?label)`, a link to the page that creates an element (shown with the role of
  the path), for an element that has its own full form (the page is opened as it is: the element is not
  linked to the record, and once saved it does not come back to it, see doc/sublist.md);
  `setListLink(?filter, ?label)`, "Open in the list", the list filtered on the record (with `ROLE_<CRUD>_INDEX`;
  the filter must be an `EntityFilterType` of the filterset of the CRUD of the elements, else a `CruditException`
  when the record is shown);
  `setAddLabel()`, `setEmptyText()`.
- **The counter of a tab** without `setCount()` is the number of elements of its first sublist granted (all pages):
  `Tab::setCount(null)` for no counter (the argument `count` of `add()` / `adds()` left null keeps the counter of the
  sublist).
- **The role of a sublist** (`setRole()`) is still checked: refused, it is not shown, not queried, not counted. **Its
  form of the tab is not built either** (not shown, a POST is not handled): in 1.x it was shown to everybody. Give the
  role of the sublist to the users who add elements.
- **`SublistFactory`** takes two more required arguments: `UrlGeneratorInterface` and
  `AuthorizationCheckerInterface` (`@router`, `@security.authorization_checker`). A project that extends or decorates
  the service with its own arguments must give them.
- **Fixed on the way**: the `path` of a total used the last row (`line` read outside the loop of the rows): it is not
  a link any more, as in the list; the sort of a column used the name of the field, not its `sortProperty`; the totals
  are computed after the rows, so that they always have the filter on the record.

### The history of a record *(lot 3.3.d)*

The history (`HistoryConfig`, the tab added to a `Loggable` entity, `brick/history/index.html.twig`) is the components
`Timeline`, `Timeline:Item` and `Diff` of CruditUiBundle: no more Bootstrap (`card`, `card-timeline`, `collapse`,
`data-bs-toggle`, `col-xl-*`). The most recent entry first and open; each entry is a button (`aria-expanded`) that
shows its changes in a table "Field / Before / After"; a filter by author from two authors; printed open. See
[doc/tabs.md](doc/tabs.md#history).

- **Enable the controller `timeline`** of `@2lenet/crudit-ui-bundle` in your `assets/controllers.json` (`"fetch":
  "lazy"`): without it, the filter by author does nothing (the entries still open, by the controller `disclosure`).
- **New, the value before a change.** Gedmo keeps only the new value: the value before is the last one of the field in
  the previous log entries of the same record. There is none at the creation, for a field not versioned yet, or when
  the previous entries were deleted.
- **The creation is an entry**, with its fields: the icon "creation" at the end of the timeline is gone. A deletion has
  its own icon. **A transition of a workflow** (the property of its marking changed) has its own icon, and the state is
  shown by its label (`wf.state.<place>`, as `WorkflowField`), no longer by its name.
- **A boolean is "Yes" or "No" in words**, without a green or red badge: the information is no longer given by the
  colour alone; without value, it is empty (it was "No"). **A number is in the format of the locale** (`1 234,50` in
  French, a decimal with its scale; it was `1234.50`). A relation keeps its link to the record when its CRUD is known.
- **A field empty before and after is left out** (a field without value at the creation): the count of the button
  ("3 fields") counts the others.
- **An override** reads `view.data.history`, the most recent first: each entry has `log` (the `LogEntry`), `id`,
  `action` (`create`, `update`, `remove`), `transition`, `author` (null when unknown, shown "Unknown"), `date`,
  `entity`, `other` (an entry of `otherEntities`) and `changes` (`{property: {before, after}}`, a value being
  `{value, type, raw…}` or null). **`data` is removed**: its values are `changes.<property>.after`.
- **Translations**: new keys `crudit.history.label`, `author`, `anonymous`, `caption` and `caption_entity`;
  `crudit.field.modification` ("3 modifications") is removed; in English, `crudit.history.action.*` say "Creation",
  "Update" and "Deletion".
- **Gedmo and DBAL 4**: DBAL 4 removed the type `array` of the `LogEntry` of Gedmo. Declare it again with a type that
  still reads the entries written by DBAL 3 with `serialize()`: a plain `JsonType` makes the tab fail on all the
  history before DBAL 4. See [doc/tabs.md](doc/tabs.md#the-type-array-with-dbal-4).
- **Not changed**: `HistoryConfig`, `otherEntities`, `setLogEntryClassName()`, the tab added to a `Loggable` entity,
  the role of the brick.

### The tags of a record *(lot 3.3.e)*

The tags (`TagConfig`, `brick/tag/index.html.twig`) are toggle buttons (the `Tag` of CruditUiBundle, `aria-pressed`),
grouped by the groups of your datasource (each group named by its label), as in the mockup. A click shows the new
state at once; if the route refuses, the tag is put back as it was, with a toast that stays. Each change is announced
to assistive technologies. See [doc/brick/tags.md](doc/brick/tags.md).

- **Your tag route is called in POST**, no longer in GET: a route declared with `methods: ['GET']` answers 405. The
  body holds `_token` and `active`.
- **Check the CSRF token `crudit_tag`** (`TagConfig::TOKEN_ID`) in the field `_token`, as the edit in place does with
  its own token:
  `$this->isCsrfTokenValid(TagConfig::TOKEN_ID, $request->request->getString('_token'))`. It is not the token
  `crudit` of 1.x, sent in the header `X-CSRF-Token` and checked by `denyAccessUnlessCsrfValid()`: a route written
  for 1.x must change this check.
- **`active`** is the state wanted: `1` to add the tag, `0` to remove it. A route that just switches the tag still
  works, but read `active`: a record open twice no longer switches the tag the wrong way.
- **The answer**: a 2xx is a success (the body is not read), not a redirect (an expired session sent to the login
  page is a failure). Anything else puts the tag back; the `message` of a JSON
  body (`{"message": "…"}`) is added to the toast. In 1.x only a 200 was a success.
- **Without the role `editRole`**, only the tags of the record are shown, as badges, grouped; "No tag." when there
  are none. In 1.x every tag was shown with a disabled checkbox.
- **The templates are written again**: `brick/tag/index.html.twig` keeps the block `group_tags` (a group, `group` =
  `{label, tags}`) and `_tag.html.twig` the block `tag` (`tag` = `{id, label, active, url}`); the view gives `groups`,
  `editable` and `token` instead of `tags`, `currentTags`, `editRoute` and `editRole`. The classes `crudit-tag`,
  `crudit-tag-input` and the badges `bg-primary` / `bg-secondary` are removed.
- **The title** (`setTitle()`) is an `h3` (it was an `h2`) with the class `crudit-tags__title`; `setTitleCss()` adds
  its classes to it, it no longer replaces the class of the title.
- **Enable the controller `tags`** of `@2lenet/crudit-bundle` in your `assets/controllers.json`
  (`"tags": {"enabled": true, "fetch": "eager"}`). `assets/sb-admin/js/tag.js` is deleted.
- **`TagFactory`** takes four more required arguments: `AuthorizationCheckerInterface`, `UrlGeneratorInterface`,
  `CsrfTokenManagerInterface` and `PropertyAccessorInterface` (`@security.authorization_checker`, `@router`,
  `@security.csrf.token_manager`, `@property_accessor`). A
  project that extends or decorates the service with its own arguments must give them.
- **Not changed**: `TagConfig::new($datasource, $editRoute, $editRole, $getTagsMethod)`, the method `getTags()` of
  the datasource and what it returns (`tags`, plain or grouped, and `currentTags`), the two parameters `id` and `tag`
  of the route. A tag of `currentTags` is the same object as in `tags`, or has the same `id`.

### The record that is its own form *(lot 3.3.g)*

New, and off by default: with `getShowMode()` returning `CrudConfigInterface::SHOW_MODE_FORM`, the record is the form
to edit it (the one of the edit page, the sections of `getShowFormSections()`), its tabs below. Saved, the record is
shown again; "Discard changes" loads it again; Ctrl+S saves. When the user may not edit the element (the role
`ROLE_<CRUD>_EDIT`, or "Edit" disabled by `canEdit()` or `setDisabledReason()`), the record is read, with the reason
at its top. See [doc/crud.md](doc/crud.md#the-record-that-is-its-own-form). Nothing changes for a CRUD that does not
set it, except:

- **`CrudConfigInterface` has two methods more**, `getShowMode()` and `getShowFormSections()`: a class that
  implements the interface without extending `AbstractCrudConfig` must add them (`'read'` and `null`).
- **A page more, `CrudConfigInterface::SHOW_FORM`**, in `getBrickConfigs()` (from `getShowFormBricks()`), only in
  mode form. A project that overrides `getBrickConfigs()` and builds its array without the one of the parent has no
  such page: its record stays read. A project that changes the bricks of `SHOW` (a template, a brick more) does the
  same on `SHOW_FORM`, or overrides `getShowFormBricks()`.
- **"Edit" leads to the record in mode form** (the action of the lines of `getItemActions()`, so the list and the
  sublists); the edit page stays valid. A project that overrides `getItemActions()` with its own `EditAction` keeps
  its link: point it to `getPath(CrudConfigInterface::SHOW)`.
- **`ShowFactory`** takes a fifth argument, `ShowMode`; the controllers of the CRUD subscribe to `ShowMode`
  (`AbstractCrudController::getShowMode()`).
- **Forms of the record and of its tabs**: they share the page, so they must not share their name (the block
  prefix of their type): refused with an exception, both would be sent together.
- **The status** (the first workflow field, `isShowStatusInHeader()`) leaves the header of the record that is its own
  form: it is the first field of the form (of its first section), its transition applied with the save, its guards evaluated on the values
  typed (see [doc/crud.md](doc/crud.md#the-record-that-is-its-own-form)). A route more, `<crud>_statuspreview`
  (`POST /status-preview/{id}`), in the controllers of the CRUD (`TraitCrudController`); enable the Stimulus controller
  `record-status` of CruditBundle in `assets/controllers.json` (`enabled: true, fetch: eager`): without it, the status
  offers the transitions the values saved allow, a transition `danger` is not confirmed, and the save still checks
  them.
- **`FormFactory`** takes a `RecordStatus` as a ninth argument, **optional**: a project that extends it must pass it
  on from its constructor, or the record that is its own form has no status in its form, and none in its header
  either: `LinksFactory` (`RecordStatus` as a sixth argument, optional) takes it out of the header when the form of
  the record should have it.

### Workflows *(lot 3.4.c)*

The state of an element (`WorkflowField`, `field/workflow.html.twig`) is a `Status` of CruditUiBundle, its label
`wf.state.<place>` always written; with transitions, the button of a menu. Its markup is all new: an override of
`field/workflow.html.twig` is to be rewritten on the Twig function `crudit_workflow(resource, name)` (see
[doc/workflow.md](doc/workflow.md)).

- **Colours**: declare a tone per place, in the metadata of the workflow. A tone of CruditUiBundle (`neutral`,
  `info`, `primary`, `success`, `warning`, `danger`), a hue of its extended palette (`blue`, `teal`, `green`, `lime`,
  `yellow`, `orange`, `red`, `pink`, `purple`, `indigo`, `gray`) or a colour of the project: its two tokens
  `--c-<name>-bg` / `--c-<name>-text` and the rule `.crudit-ui-tone--<name>` (see the documentation of the
  components of CruditUiBundle). Without a tone, a state is neutral (it was `bg-primary` for all).

  ```yaml
  places:
      to_plan: {metadata: {tone: warning}}
      planned: {metadata: {tone: info}}
      cancelled: {metadata: {tone: gray}}
  ```
- The option **`backgroundColor`** has **no effect** any more (deprecated): declare the tone of each place instead,
  as above (`bg-danger` → `tone: danger`).
- **The menu** lists the states the transitions lead to, not the transitions: `wf.transition.<name>` is no longer
  read. As in 1.x, a transition refused by a guard or by its role (`ROLE_<WORKFLOW>_WF_<TRANSITION>`: the name of the
  workflow, not of the CRUD) is hidden. The role is now asked **with the element as subject**: a voter of yours that
  votes on these roles receives it (the `RoleVoter` of Symfony ignores it).
- **The roles of a screen** (`Field::setRole()`, `ROLE_<CRUD>_SHOW`…) are rules of display, as in 1.x: they hide the
  status on that screen, they do not forbid the transitions (a status displayed elsewhere offers them). To forbid a
  transition, or to limit the elements it applies to (company, own elements), take its role
  `ROLE_<WORKFLOW>_WF_<TRANSITION>` away or refuse it in a voter, which receives the element.
- **An element without state** (`null`) shows "Not set" and no transition: displaying it no longer puts it in the
  initial place nor dispatches the events `entered` (1.x called `Workflow::getMarking()` while rendering).
- **Confirmation**: the dialog of the layout (`crudit-confirm`), which names the element ("INT-0412: move to
  “Planned”?") instead of one Bootstrap modal per line and per transition. A transition with the metadata
  `danger: true` (`transitions: {cancel: {metadata: {danger: true}}}`) has its button in danger.
- **The route** `<root>_workflowtransition` (`/workflow/{id}`) only answers **POST** with its CSRF token
  (`crudit_workflow_<workflow>_<id>`): a link of yours in GET (`path('app_x_workflowtransition', {id, transition, name})`) gets a
  405. It applies the transition of the workflow named, no more of every workflow of the element that allows it, and
  says the result: a toast, without a reload (controller `workflow`: enable it in your `assets/controllers.json`), or a
  flash and back to the page without JavaScript. `symfony/security-csrf` is now a dependency of the bundle, and
  **`framework.csrf_protection` must be enabled** (it is by default once `symfony/security-csrf` is installed): if
  your project sets it to `false`, the field of a workflow fails as soon as it is displayed (`csrf_token()` unknown).
  A transition refused by a listener (an exception of the component Workflow) answers a 409 and a message, no
  longer an error page. Changed from anywhere (list, record, sublist of any key, a template of yours), the status is
  replaced by `field/workflow.html.twig` rendered for the element; a template given to the field (`setTemplate()`)
  is not used by the answer. It renders the template with `resource`, `options.name`, `view.config` and
  `view.field.name` only (`view` is an array, not a `FieldView`): an override of `field/workflow.html.twig` must
  read nothing else, or it fails after a transition.
- **Removed**: the classes `crudit-wf-dropdown`, `crudit-wf-badge`, `crudit-wf-state-<state>` and
  `crudit-wf-transition-<transition>`, the translations `crudit.modal.transition.message` and
  `crudit.modal.transition.action`.
- **New**: the counters by state, `crudit_workflow_counters()` (PHP: `WorkflowCounter`) for the `Counters` component
  of CruditUiBundle. With a `CrudConfig`, they count the elements of its datasource (its restrictions; a datasource
  that is not Doctrine or of another class throws a `LogicException`); **without one, the whole table**.

### Edit in place *(lot 3.4.b)*

`Field::setEditable()`, `setEditInPlace()` and `setEditableIf()` work as before; what the user sees and the markup are
new. Enable the controller `inline-edit` of `@2lenet/crudit-bundle` in your `assets/controllers.json`
(`fetch: eager`): without it the button does nothing.

- **The cell**: the value, then a real `<button>` (the pencil, always visible, named « Edit Amount (INT-2026-0412) »).
  A click opens a small panel under the value, in the top layer: the line of the table does not grow, the sticky
  column of the actions does not cover it. Enter saves, Escape cancels (the focus goes back to the pencil), as a click
  outside. The editor is built when it is opened (from the template of the layout, `layout/_eip.html.twig`, block
  `eip_template` of `layout/base.html.twig`): a table carries no form in its cells. A project that does not extend the
  layout of Crudit must include this template once in its own.
- **A boolean** is a switch with its state written (Yes / No) that saves on a change; if the server refuses, it goes
  back to its state and a toast says why. `reverseColors` has no effect in edit (the state is written).
- **A choice or an entity** is edited with the list with search of CruditUiBundle (Tom Select is gone). Its choices
  are asked to the server when the editor is opened (`GET editdata/{id}?control=choice|entity&field=<name>`), not
  carried by every cell. An entity needs an `autocomplete` route (the one of its CRUD, or `Field::setAutocompleteUrl()`).
  A field with several values (`multiple`, a collection) is not editable in place.
- **Saving**: the panel is busy (`aria-busy`), the value shown changes **after** the answer of the server (it was
  changed at once, even when the save failed). On success, `editdata` answers the field **rendered again** (`html`:
  the formatted value, in the locale of the request, as the page shows it), a message (« INT-01: Technician saved. »),
  and the page replaces every copy of the value (the table renders a cell twice: its line and its card) and gives the
  focus back to the pencil. On an error the panel stays open with the message of the server (the validator of the
  entity, or the generic one), the field is `aria-invalid` and described by it, and the value of the page is the old
  one. The local checks (required, bounds of the type) use the texts of Crudit, not those of the browser.
- **The raw value** goes in the editor, the formatted one stays on the page: an amount is edited as `250.5`, a date as
  `2026-12-24`, a date and time as `2026-12-24T10:30` (`datetime-local`: the time was lost before).
- **`fieldsToUpdate()`** is kept: the cells it names are replaced and highlighted for a moment. **`eipToUpdate()` is
  no longer needed** (the answer carries the field with its controller, which connects by itself); the key is still
  sent and ignored. Remove the method, and the call from the templates that rendered `crudit-eip` by hand.
- **Your field templates**: a template that extends `field/<type>.html.twig` and overrides the block `value` is edited
  in place without more work (the button follows the block). One that rewrote the whole `{% if view.field.editInPlace %}`
  branch must be rewritten: use `crudit_eip(view, resource, type, raw)` (`null` when the value is not editable here;
  `type`: `text`, `textarea`, `email`, `tel`, `url`, `number`, `date`, `datetime-local`, `choice`, `entity`, `switch`),
  put `eip.attr` on the root of the value (`include('@LleCrudit/field/_eip_attr.html.twig')`) and include
  `@LleCrudit/field/_eip_trigger.html.twig` after the value, as `field/text.html.twig` does.
- **The route** of the edition: `edit_route` of `setEditable()`, else `app_crudit_<entity>_editdata`, else
  `app_<entity>_editdata`. The role `ROLE_<CRUD>_EDIT` is required, and `editRole` of the field, as before.
- **CSRF token** (new): the POST of `editdata` must carry `_token`, valid for the editors
  (id `crudit_eip`, one for all the cells). `crudit_eip()` puts it in the cell and the controller sends it; a request without it, or with
  a wrong one, gets a 403 and nothing is saved. The POST also checks, as the GET does, that the field is declared
  editable by the CRUD (`getEipFields()`, since 1.21: `getFields()` and the list and show bricks, but no longer the sublists, whose cells are signed), that its role and `editRole` are granted and that `setEditableIf()` says yes (the first definition that is editable and allowed
  wins; a refusal is logged with its reason), and it takes
  **one field** per request: a request that writes another property gets a 403 (a 400 when `data` is not an object with
  one key). **The fields of a sublist** are declared on the parent CRUD but saved by the CRUD of the element, which does not
  declare them: the cell signs the address of its element, its field, its `editRole`, the CRUD that declares the sublist and an expiry of 12 hours (`_scope`, HMAC with
  a key derived from `kernel.secret`) and the server accepts a field of no definition only with that signature, for
  that element only. It finds the field again in the sublists of that CRUD: its role, `editRole` and `setEditableIf()` are
  checked again at the save, and its options (choices, format) are known. A cell out of a sublist, in a template of the
  project that calls `crudit_eip()`, has no such definition: `setEditableIf()` is checked at the rendering only.
  A boolean whose value is `null` is shown as « No » by its switch and becomes true on the first click.
  A project that posts to `editdata` by its own script must send it.
- **`lle_crudit.eip_strict: false`** still accepts, with a warning in the logs, a field that is not declared or that its
  role, `editRole` or `setEditableIf()` refuse. For the time of a migration only: the CSRF token, one field per request
  and `ROLE_<CRUD>_EDIT` are required all the same.
- **CSS and JS hooks**: `crudit-eip`, `crudit-eip-value`, `crudit-eip-input`, `crudit-eip-submit`, `crudit-eip-cancel`
  and `.editable-error-block` are **removed**. The root of an editable value is `crudit-value crudit-eip`; the pencil
  `crudit-eip__trigger`; the panel `crudit-eip__panel`; a value just saved `crudit-eip--updated`. Style them with the
  tokens (`--c-surface`, `--c-border`…), not with Bootstrap.
- `addFlash()` of `editinplace.js` is gone: the message is a toast (`crudit-ui:toast` on `document`).

### The rich text editor *(lot 3.2.e)*

`CKEditorType` and **FOSCKEditorBundle are gone**: the in-house editor of CruditUiBundle (a toolbar and an editing area,
without a dependency, see `docs/forms.md` of that bundle) replaces them, in a new type, **`RichTextType`**.

- **Replace `CKEditorType` by `RichTextType`**. The options of FOSCKEditor (`config`, `config_name`, `plugins`, `styles`…)
  are no longer there: the form refuses them (`UndefinedOptionsException`). The tools are chosen by `tools`
  (`['bold', 'italic', '|', 'link']`; `'|'` separates two groups; by default all of them: `undo`, `redo`, `style`,
  `size`, `bold`, `italic`, `underline`, `color`, `background`, `align-left`, `align-center`, `align-right`,
  `align-justify`, `link`, `quote`, `bulleted-list`, `numbered-list`, `outdent`, `indent`; the palettes are the options
  `colors` and `backgrounds`). `required` is `false` by default: the controller `rich-text` takes `required` away from the
  hidden textarea (`aria-required` instead) and the server refuses an empty value, so `required: true` works with it.
  The height is `attr: {rows: 20}` (8 lines by default). The type is a `TextareaType`: the field is still a textarea
  that the form sends, **it is the whole editor without JavaScript**.
- **Remove FOSCKEditorBundle**: `friendsofsymfony/ckeditor-bundle` from your `composer.json`, `FOS\CKEditorBundle\FOSCKEditorBundle`
  from `config/bundles.php`, `config/packages/fos_ckeditor.yaml`, its entries of `twig.form_themes`
  (`@FOSCKEditor/Form/ckeditor_widget.html.twig`), its route and its assets (`assets:install`, `bundles/fosckeditor`).
  The bundle removes `@ckeditor/ckeditor5-build-classic` from its `package.json`: remove it from yours if you load it.
- **The controller `rich-text`** (`fetch: lazy`) must be enabled in your `assets/controllers.json`
  (`@2lenet/crudit-ui-bundle`): without it the field stays a textarea of HTML.
- **The HTML saved**: **the old HTML is cleaned the first time the form is sent, even if the user did not touch the
  field.** The editor shows and writes a short list of elements (`p`, `h2` to `h4`, `strong`, `em`, `u`, `span[style]`,
  `a[href]`, `blockquote`, `ul`, `ol`, `li`, `br`; the style is the colours, the size and the alignment): a table, an
  image, a class or another style of HTML saved by CKEditor is not shown in the editor and is lost. A text that is sent
  exactly as it was read (the field was not changed) is **not** cleaned and stays as it is in the database; as soon as the
  user changes it, the whole text is cleaned. *Heading 1, 2, 3* are `h2`, `h3`, `h4`. An empty editor (`<p><br></p>`)
  is saved as `null`. Before the migration, **look for the tables, images and classes** of the saved texts
  and decide whether `extra_elements` (below) must keep them.
- **The sanitizer is `HtmlSanitizer`** (`symfony/html-sanitizer`, required by the bundle), not HTMLPurifier any more
  (`ezyang/htmlpurifier` is no longer required). It cleans what a `RichTextType` and a `MarkdownType` send, and what the
  `sanitize` filter and the fields `CKEditorField` and `MarkdownField` show. **It allows less than HTMLPurifier**: `p`, `br`,
  `strong`, `em`, `b`, `i`, `u`, `s`, `span`, `blockquote`, `ul`, `ol`, `li`, `h1` to `h6`, `code`, `pre`, `hr`; the only attributes are the `href` of `a` and the `style` of `span`, paragraphs, headings and
  list items (only the colour, the background, the size and the alignment: `StyleAttributeSanitizer`) (`http`, `https`, `mailto`, `tel` or a relative address; `rel="noopener noreferrer"` is added). Tables and images, that
  HTMLPurifier let through, are dropped, and so are the images of a Markdown text (`![](…)`) when it is shown. A project that needs more adds elements in its configuration, or gives its own
  `SanitizerInterface`:

  ```yaml
  lle_crudit:
      sanitizer:
          extra_elements:
              table: []          # element: the attributes it may keep
              tr: []
              td: [colspan]
              a: [title]         # added to the attributes of the bundle (the href stays)
              img: [src, alt]    # only an absolute address (https): a relative src="/uploads/…" is dropped
  ```

  A `style` given to another element (`td: [style]`, `div: [style]`) is silently dropped: the only styles kept are those of
  the editor, on `span`, `p`, `h2` to `h4`, `li` and `blockquote`, so that no free CSS gets through.

  The same list should be given to the editor if the users must write these elements: the editor of the browser only
  writes the short list above, and drops the rest on a paste.
- **HermesBundle** (the mail templates of type `ckeditor`) uses `CKEditorType` in `MailType`, `TemplateType` and
  `PersonalizedTemplateType`: only its version made for Crudit 2.0 (lot 5.8 of the plan) uses `RichTextType`. The value of
  `Template::TYPE_CKEDITOR` stays `'ckeditor'` in the database.
- **The field `CKEditorField`** (the display) keeps its name for now.

### The Markdown editor *(lot 3.2.e)*

`MarkdownType` keeps its name and gets the editor of CruditUiBundle (a toolbar and a preview around the textarea, see
`docs/forms.md` of that bundle) in place of **EasyMDE**, which is gone.

- **The controller `markdown-editor`** (`fetch: lazy`) must be enabled in your `assets/controllers.json`
  (`@2lenet/crudit-ui-bundle`): without it the field stays a plain textarea of Markdown, which works.
- **The preview comes from the server**: import the routes of the bundle (`@LleCruditBundle/Resources/config/routes.yaml`, as
  for the global search and the saved filters). `POST /crudit/markdown/preview` (CSRF token, 200,000 characters at most)
  answers the HTML the page shows for this text, so the preview is what the field will show. Without the route the editor
  has no preview tool; `'preview' => false` leaves it out on purpose. The route is **to be covered by the
  `access_control` of your project**, as the saved filters: the CSRF token (bound to the session) is its only check, it
  reads and writes no data. The token is kept in the session: a form rendered without one (stateless firewall, command,
  mail) has no preview tool, it does not fail.
- **EasyMDE**: remove `easymde` from your `package.json`, `import 'easymde/dist/easymde.min.css'` from your SCSS and
  `assets/sb-admin/js/markdown_textarea.js` from your imports (the file is deleted). The class `markdown-editor` is no longer
  put on the textarea (the editor is the widget `crudit_markdown_widget` of the form theme): a CSS or a script that
  looked for `textarea.markdown-editor` finds nothing.
- **What is sent is no longer cleaned**: the Markdown is saved as it is typed. The old `MarkdownType` ran the sanitizer on
  it, which turned the `>` of a quote into `&gt;` and an `&` into `&amp;` and so changed the Markdown. This is also a
  **security** matter: the text in the database is no longer clean. It is cleaned every time the field `MarkdownField` or
  the preview shows it, but **any other display must go through the `sanitize` filter**: a template of yours with
  `markdown_to_html|raw`, an export, a PDF, a mail. Write `markdown_to_html|sanitize` (the bundle's `SanitizerInterface`
  does the same in PHP). Texts saved by the old editor may hold `&gt;` and `&amp;`: find them with
  `SELECT id FROM my_table WHERE my_column LIKE '%&gt;%' OR my_column LIKE '%&amp;%';` and, if quotes seem lost, restore
  them with `UPDATE my_table SET my_column = REPLACE(REPLACE(my_column, '&gt;', '>'), '&amp;', '&');` (`&lt;` and the
  quotes `&quot;`, `&#039;` the same way, after checking what the rows hold).
- **Titles**: the *Style* menu writes `#` (title), `##` (subtitle) and `###` (small title); the field and the preview show
  them as `h4`, `h5` and `h6`, under the `h1` of the page, in three sizes. A text already saved (written with EasyMDE or by
  hand) is not changed, but the menu reads the level of a line by its number of `#`: `##` reads *Subtitle*, and `####` and
  beyond read *Normal* although the page still shows them as titles. Choosing a style rewrites the level of the line.
- **The options**: `tools` (`undo`, `redo`, `style`, `bold`, `italic`, `link`, `quote`, `code`, `bulleted-list`,
  `numbered-list`, `outdent`, `indent`, `preview`; `'|'` separates two groups; by default all of them) and `preview` (`true`). The constructor
  of `MarkdownType` no longer takes a `SanitizerInterface`: a class that extends it must follow.
- **The form theme: the block prefix changes.** The old `MarkdownType` defined `getName()`, which Symfony no longer calls,
  so its prefix was the one computed from the class, `markdown`: the blocks of a project theme were `markdown_widget`,
  `markdown_row` and `markdown_label`. The prefix is now `crudit_markdown` (`getBlockPrefix()`), so **these blocks are
  no longer used, without an error**: rename them `crudit_markdown_widget`, `crudit_markdown_row` and
  `crudit_markdown_label`. The widget of the bundle replaces a project `markdown_widget`; `form/_markdown.html.twig` of
  CruditUiBundle can be included alone.
- `doc/markdown.md` is updated: no `npm install easymde` any more.

### Security of the routes *(crudit#699)*

The security audit of 1.23 and 1.24 is in 2.0 too. **From 1.24**, only the points marked *2.0* are new. **From 1.23**, read
[UPGRADE-1.24.md](UPGRADE-1.24.md) as well, except its point 5 (the templates of the actions are new) and what it says of the
cron widget (loaded from CruditUiBundle). **From an older version**, read [UPGRADE-1.23.md](UPGRADE-1.23.md) too, except its points 1 (the meta is in the layout), 3 (tags: see
[above](#the-tags-of-a-record-lot-33e)) and 10 (CKEditor: see [the rich text editor](#the-rich-text-editor-lot-32e)).

- **`delete` only answers POST with the token `crudit`**: a link written by hand gets a 405. Use a form, or give the address to
  `data-crudit-post`. An override of `delete()` declares `methods: ['POST']` and calls `denyAccessUnlessCsrfValid()`. See
  [doc/csrf.md](doc/csrf.md).
- *2.0* **A layout of your own** that does not extend `@LleCrudit/layout/base.html.twig` needs the
  `<meta name="crudit-csrf-token">` **and** the dialog `modal/_confirm.html.twig`, whose controller `confirm` sends the POST
  (`csrf.js` and `action.js` of `sb-admin` did it in 1.23).
- *2.0* **Tests and scripts that delete**: the button has `data-confirm-method="POST"`, and "Confirm" has no address any more.
- **`setMethod('POST')`** sends another action in POST. *2.0*: such an action is a button, not a link.
- **`getDatasourceParams()`** has a third parameter, `?array $sortableProperties = null`: add it to your overrides.
  The sort of the URL only accepts the sortable columns.
- **The roles of the bricks and of the tabs** are checked before they are built, for every type of brick
  *2.0*: a tab does not build a sublist refused either.
- **Default roles**: a brick of a tab, an action and a link of the menu without `setRole()` require a role named after them
  (`ROLE_BOOK_SUBLIST_INFOS`, `ROLE_BOOK_ACTION_COPY`, `ROLE_MENU_SETTINGS`): **grant them**, or they are hidden. A tab without
  role is shown when one of its bricks is. *2.0*: `PrintAction` too (`ROLE_<CRUD>_ACTION_PRINT`), and a tab whose only form is
  refused for the record is hidden. See [actions](doc/crud.md#default-role-of-an-action), [tabs](doc/tabs.md#default-roles) and
  [menu](doc/menu.md#roles-of-the-menu).
- **`canEdit()`** locks `/edit/{id}`, the edit in place and the forms of the tabs, not only the button. *2.0*: the button of
  the edit in place is not shown either, and `setDisabledReason()` still only changes the display.
- **The role of a field** also hides it from the totals, the ruptures, the export and the history, and hides `createdAt`,
  `createdBy`, `updatedAt` and `updatedBy` (*2.0*: in the header of the record).
- **An export** has 20 000 rows at most (`ExportParams::setMaxRows()`). *2.0*: the dialog of the export says it.
- **The voters** get the element in `show`, `edit`, `delete`, `editdata`, `sort` *(2.0: and `status-preview`)*, and `null` for an
  unknown id. See [doc/crud.md](doc/crud.md#security-of-the-crud-routes).
- **The route `autocomplete`** needs `ROLE_<NAME>_INDEX`, `ROLE_<NAME>_SHOW`, or a page that shows the field; its `limit` is 20 by
  default, at most 100. Remove `*_autocomplete` from `ROLE_USER_ROUTES` of your test of the routes.
- *2.0* **Removed**, deprecated in 1.23: `AbstractCrudConfig::SORT_FIELD_PATTERN`, `SORT_ORDERS` and `normalizeSortOrder()`
  (`Lle\CruditBundle\Datasource\SortProperty`), and the Twig function `entity_id_to_tomselect()`. `BrickBuilder` and
  `FormFactory` require their `AuthorizationCheckerInterface`.
- *2.0* **Not in 2.0**: `entity_ids_to_tomselect()` and `sanitize_ckeditor` (no Tom Select nor CKEditor any more).

## 8. JavaScript

*Draft, completed by lots 1.1 and 3.2.*

- The modules of `assets/sb-admin/js` are removed. The behavior is provided by Stimulus controllers.
- New controller `print` (`PrintAction`, lot 3.1.a): enable it in your `assets/controllers.json`, as the other
  controllers of `@2lenet/crudit-bundle`.
- New controller `selection-bar` (batch actions, lot 3.1.c): enable it in `@2lenet/crudit-ui-bundle` of your `assets/controllers.json`.
- New controller `pager` (the rows per page of the list, lot 3.1.d): enable it the same way.
- New controllers `filters`, `filter-field` and `filter-period` (the filters, lot 3.1.e): same file, same package.
- New controller `saved-filters` (the saved filters, lot 3.1.f): same file, same package.
- New controller `workflow` (the transitions of a workflow, lot 3.4.c): enable it in your `assets/controllers.json`.
- New controller `inline-edit` (edit in place, lot 3.4.b): enable it in your `assets/controllers.json`, as the other
  controllers of `@2lenet/crudit-bundle`. `assets/sb-admin/js/editinplace.js` is deleted: see [Edit in place](#edit-in-place-lot-34b).
- New controller `tags` (the tags of a record, lot 3.3.e): enable it the same way. `assets/sb-admin/js/tag.js` is
  deleted: see [The tags of a record](#the-tags-of-a-record-lot-33e).
- Importing `form.js`, `filters.js` or `editinplace.js` from `vendor/` (`initTomSelect`,
  `initChoiceTomSelect`…) no longer works. A field of a form rendered by Crudit (or with the theme of CruditUiBundle)
  needs no call: the controller `combobox` connects to every list with search, also those added later (a row of a
  collection, a modal, a Turbo frame). A list written by hand in a template: include
  `@LleCruditUi/form/_combobox.html.twig` (its header gives the values) instead of calling `initTomSelect()`.
- New controller `markdown-editor` (the Markdown editor, lot 3.2.e): enable it in `@2lenet/crudit-ui-bundle` of your
  `assets/controllers.json` (`fetch: lazy`), as `rich-text`.
- New controller `combobox` (lists with search, lot 3.2.c): enable it in `@2lenet/crudit-ui-bundle` of your
  `assets/controllers.json` (`fetch: lazy`).
- New controllers `collection` and `file-drop` (collections and files, lot 3.2.c): enable them the same way.
  `sb-admin/js/form_collection.js` is removed: a collection needs no call, also in a modal or a Turbo frame.
- `tom-select` is no longer a dependency of Crudit's `package.json`: declare it in yours if you still use it.
- Tom Select, CKEditor and EasyMDE are replaced by in-house components. HTML already saved by
  CKEditor is read as is. FOSCKEditorBundle is no longer needed: see [the rich text editor](#the-rich-text-editor-lot-32e)
  and [the Markdown editor](#the-markdown-editor-lot-32e).
- If your project imported `bootstrap`, `jquery` or `@popperjs/core` thanks to Crudit's
  `package.json`, declare them in yours.

## 9. Other bundles

*Completed by lot 5.8.* HermesBundle, ConfigBundle, EntityFileBundle, CredentialBundle and
CruditPlatformBundle must be at a version compatible with Crudit 2.0: *versions to be filled*.

## 10. Languages, dates and numbers

*Lot 1.4.*

**Translations.** The bundles are translated in fr, en, de and it. No key of the `LleCruditBundle` domain
is renamed or removed. New keys: `crudit.action.edit`, `delete`, `show`, `add`, `export`, `filter`,
`search`, `reset`, `close`. A project in another language (Arabic…) translates the `LleCruditBundle`
and `LleCruditUiBundle` domains in its own `translations/`.

**Language and direction.** The layout puts `lang` and `dir` on `<html>`, from the locale of the request
(`ui_lang()`, `ui_dir()` of CruditUiBundle): the page is right-to-left in Arabic, Persian, Hebrew and
Urdu (`lle_crudit_ui.rtl_languages`). If you overrode the layout, do the same.

**Dates and numbers follow the locale** (breaking: they were in the French format whatever the
locale). The fields, the filter badges, the history and the creation and update dates use the format
of the locale of the request, always in Latin digits and in the Gregorian calendar:

| Field | Before | After, by default |
|---|---|---|
| `DateField` | `format: 'd/m/Y'` | `format: null`: `13/10/2026` in fr, `10/13/2026` in en |
| `DateTimeField` | `format: 'd/m/Y H:i'` | `format: null`: `13/10/2026 09:05` in fr, `10/13/2026, 9:05 AM` in en |
| `NumberField` | `decimal_separator: ','`, `thousands_separator: ' '` | `null`: `1 234,56` in fr, `1,234.56` in en |
| `NumberField`, one separator given | the other one: `,` or `' '` | unchanged: the other one keeps its former French default (`thousands_separator: '.'` gives `1.234,50`, in en too) |
| `IntegerField` | `thousands_separator: ' '` | `null`: separator of the locale |
| `CurrencyField` | `locale`: locale of the main request | `locale: null`: locale of the request, in Latin digits |

The dates always have the year in 4 digits, the rest follows the short format of the locale, leading zeros included
(`05/01/2026` in fr, `1/5/2026` in en). The history brick follows the locale too (dates, times, in the
timezone of Twig as the date of each change).

The French screens look the same, but **the thousands are now separated by a narrow no-break space
(U+202F)** instead of a space: the functional tests of your project that compare texts (Behat, Panther,
snapshots) must be updated, `1 234,56` no longer matches. To keep a fixed format, give it to the field:

```php
DateField::new('dateLivraison')->setOptions(['format' => 'd/m/Y']);
NumberField::new('poids')->setOptions(['decimal_separator' => ',', 'thousands_separator' => ' ']);
CurrencyField::new('montant')->setOptions(['locale' => 'fr']);
```

The exports (CSV, Excel) do not change: a date without format is exported as `d/m/Y` (`d/m/Y H:i`
for a date and time).

In your templates, replace `|date('d/m/Y')`, `|number_format(…)` and the `format_*` filters by the
filters of CruditUiBundle, which follow the locale: `ui_date('short')`, `ui_datetime('short', 'short')`,
`ui_number`, `ui_currency('EUR')` (see `docs/languages.md` of CruditUiBundle).

If you extended these classes: the constructor of `CurrencyField` no longer takes the `RequestStack`,
the one of `HistoryFactory` takes the `FormatExtension` of CruditUiBundle.
