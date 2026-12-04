## CSRF protection

The routes of Crudit that change data are protected against CSRF: they need a POST request and the CSRF token `crudit`.

| Route              | Method | Token sent in               |
|--------------------|--------|-----------------------------|
| `delete/{id}`      | POST   | `_token` field of the form  |
| `workflow/{id}`    | POST   | `_token` field of the form  |
| `editdata/{id}`    | POST   | `X-CSRF-Token` header       |
| `sort`             | POST   | `X-CSRF-Token` header       |

Without the token, or with a wrong one, the route answers 403. A GET on `delete` or `workflow` answers 405.

`framework.csrf_protection` must be enabled. The token `crudit` is a session token: do not add it to `stateless_token_ids`.

The layout writes the token in `<meta name="crudit-csrf-token">`. The JavaScript of Crudit reads it there.

### Your own links

A link to `delete` or to a workflow transition does not work anymore. Use a form:

```twig
<form method="post" action="{{ path('app_crudit_order_delete', {id: order.id}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('crudit') }}">
    <button type="submit" class="btn btn-danger">Delete</button>
</form>
```

Or keep a link and put the URL in `data-crudit-post`: Crudit sends it as a POST form with the token.

```twig
<a href="#" data-crudit-post="{{ path('app_crudit_order_delete', {id: order.id}) }}">Delete</a>
```

### Your own actions

`DeleteAction` is sent in POST. To send another action in POST (with the token), call `setMethod('POST')`:

```php
ItemAction::new('action.archive', $this->getPath('archive'))->setMethod('POST');
```

Your route must then accept POST and check the token (see below).

### Override of a route

When you override `delete` (or another protected route) in your controller, add `methods: ['POST']` and check the token with `denyAccessUnlessCsrfValid()` before changing anything:

```php
#[Route('/delete/{id}', methods: ['POST'])]
public function delete(Request $request): Response
{
    $this->denyAccessUnlessCsrfValid($request);

    // ...
}
```

If your method calls the delete of the trait (`traitDelete`...), the token is also checked there, but check it first anyway: your code runs before.

`denyAccessUnlessCsrfValid()` reads the `_token` field, or else the `X-CSRF-Token` header. Use it on your own routes too, for example the route of the [tags](brick/tags.md).
