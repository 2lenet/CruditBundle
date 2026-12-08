## CSRF protection

The routes of Crudit that change data are protected against CSRF: they need a POST request and the CSRF token `crudit`.

### Behavior change (1.23.0)

- A GET on `delete` or `workflow` answers 405: a link written by hand to these routes does not work anymore
  (see [your own links](#your-own-links)).
- `framework.csrf_protection` must be enabled, also in the `test` environment (`when@test`).
  It is enabled by default with `symfony/security-csrf`, which Crudit requires.
  If it is disabled, `csrf_token()` in the layout throws a `LogicException`: every page of Crudit fails.
- The JavaScript of the [tags](brick/tags.md) calls your tag route in POST: a route declared with `methods: ['GET']` answers 405.
- Only `AbstractAction` has `getMethod()` and `setMethod()`, not `ActionInterface`:
  An action of your own that implements `ActionInterface` without `AbstractAction` is sent in GET.

| Route              | Method | Token sent in               |
|--------------------|--------|-----------------------------|
| `delete/{id}`      | POST   | `_token` field of the form  |
| `workflow/{id}`    | POST   | `_token` field of the form  |
| `editdata/{id}`    | POST   | `X-CSRF-Token` header       |
| `sort`             | POST   | `X-CSRF-Token` header       |

Without the token, or with a wrong one (expired session...), `delete` and `workflow` redirect to the previous page (the list by default) with an error message,
the other routes answer 403. A GET on `delete` or `workflow` answers 405.

`framework.csrf_protection` must be enabled. The token `crudit` is a session token: do not add it to `stateless_token_ids`.

The layout writes the token in `<meta name="crudit-csrf-token">`. The JavaScript of Crudit reads it there.

If you write your own layout instead of extending `@LleCrudit/layout/sb_admin/layout.html.twig`, add this tag in its `<head>`:

```twig
<meta name="crudit-csrf-token" content="{{ csrf_token('crudit') }}">
```

Without it, the requests of Crudit answer 403 and the browser console shows a warning.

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

A POST action is sent as a form in the current tab: its `target` (`_blank`...) has no effect.
`setMethod('POST')` has no effect on a batch action either: batch actions are sent in GET.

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
