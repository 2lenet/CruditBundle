# Twig extensions

Crudit provide some twig helpers.

## How to create link to a filtered page

You can create links to a filtered page with `crudit_route_filtered_link` Twig function.

```twig
{{ crudit_route_filtered_link('entity', {
    'field1': {'value', 'value1'},
    'field2': {'value': 'value2', 'op': 'operator2'}
}) }}
```

The operator is not required, default is "eq".
To filter with an entity, just set the id of the resource into the Twig function.

Example :

```twig
{{ crudit_route_filtered_link('user', {
    'status': {'value': 'generated', 'op': 'neq'},
    'active': {'value': '2023-01-01', 'to': '2023-12-31'},
    'establishment': {'value': 1}
}) }}
```

## Safe link from a saved URL

`crudit_safe_url` returns the URL when it can be a link (`http://` or `https://` with a host, trimmed), `null` otherwise
(`javascript:`, `data:`, `//host`, `www.example.com`...). Use it when you write a link from a value saved by a user:

```twig
{% set url = value|crudit_safe_url %}
{% if url %}
    <a href="{{ url }}" target="_blank" rel="noopener noreferrer">{{ value }}</a>
{% else %}
    {{ value }}
{% endif %}
```

The template of the URL field (`UrlField`, Doctrine type `url`) does this.
Crudit only checks the value when it is displayed: to refuse it when it is saved, add `Assert\Url` on your entity.

### Behavior change (1.24.0)

The URL field displays a value that is not an `http(s)` URL (`ftp:`, `mailto:`, `www.example.com`, a relative path...)
as text, no longer as a link. The links of the URL field and the external links of the menu that open
in a new tab get `rel="noopener noreferrer"`.

For an email address, use an `EmailField` instead: it displays the address as a `mailto:` link. Save the address
without the `mailto:` prefix, the field adds it.
