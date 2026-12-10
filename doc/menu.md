# Menu

How to do a menu hierarchy

**1. Internal links**

```php
    LinkElement::new(
        'menu.parametrage',
        null,
        Icon::new('/img/icons/gear.svg', Icon::TYPE_IMG)
    ),
    LinkElement::new(
        'menu.especes',
        Path::new('app_crudit_espece_index'),
        Icon::new('/img/icons/growing-seed.svg', Icon::TYPE_IMG)
    )->setParent('parametrage'),
    LinkElement::new(
        'menu.coefficients',
        Path::new('app_crudit_coefficient_index'),
        Icon::new('/img/icons/coefficient.svg', Icon::TYPE_IMG)
    )->setParent('parametrage'),
```

All menu element has a setParent() method which take the id of the parent.

The menu registry will consolidate the menu.

The id is automaticaly build with the label without the "menu.". You can force the id with setId().

### Roles of the menu

A link without `setRole()` gets a default role (1.24.0), so it is no longer shown to every logged in user:

- a link to a route of a crud requires the role of this route: `Path::new('app_crudit_book_index')` requires
  `ROLE_BOOK_INDEX` (also `_NEW`, `_SHOW`, `_EDIT`, `_DELETE`, `_EXPORT`);
- any other link requires `ROLE_MENU_<ID>`: the id of the element in upper case,
  letters and digits only, without its `menu` prefix (`menu-settings` gives `ROLE_MENU_SETTINGS`);
- the parent of a menu (no route, has children) has no role: it is displayed when one of its children is.

A role set with `setRole()` always wins. The other elements (titles, separators, user...) are still open to every logged in user.

**2. External links**

An external link can be created by adding ExternalLinkElement object to the menu.

```php
    ExternalLinkElement::new(
        'menu.google',
        'https://www.google.com',
        Icon::new('/img/icons/google.svg', Icon::TYPE_IMG)
    ),
```

By default, the target of this external link is "_blank", but it can be changed :

```php
    ExternalLinkElement::new(
        'menu.google',
        'https://www.google.com',
        Icon::new('/img/icons/google.svg', Icon::TYPE_IMG),
        '_self'
    ),
```
