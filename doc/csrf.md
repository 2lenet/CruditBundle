## CSRF protection

The routes of Crudit that change data only answer to a POST with a CSRF token.

| Route | Token | Sent in |
|---|---|---|
| `delete/{id}` | `crudit` | the field `_token` of the form |
| `sort` | `crudit` | the header `X-CSRF-Token` |
| `editdata/{id}` | `crudit_eip` | the field `_token` |
| `workflow/{id}` | `crudit_workflow_<workflow>_<id>` | the field `_token` |
| your [tag](brick/tags.md) route | `crudit_tag` | the field `_token` |

A GET on `delete`, `sort` or `workflow` answers 405. Without the token, or with an expired one, nothing is changed:
`delete` goes back to the previous page (else the list) with a message, the other routes answer 403.

`framework.csrf_protection` must be enabled, also in the `test` environment (it is by default with
`symfony/security-csrf`, which Crudit requires): without it, `csrf_token()` does not exist and every page fails. The tokens
are kept in the session: do not add them to `stateless_token_ids`.

### The layout

`@LleCrudit/layout/base.html.twig` writes the token `crudit` in its `<head>`, and the Stimulus controller `confirm` (in
the dialog of the layout, block `modal_confirmation`) reads it there. A layout of your own that does not extend it needs
both:

```twig
<meta name="crudit-csrf-token" content="{{ csrf_token('crudit') }}">
{# in the <body> #}
{% include '@LleCrudit/modal/_confirm.html.twig' with {id: 'crudit-confirm'} only %}
```

### Your own links

A link to `delete` does not work. Use a form:

```twig
<form method="post" action="{{ path('app_crudit_order_delete', {id: order.id}) }}">
    <input type="hidden" name="_token" value="{{ csrf_token('crudit') }}">
    <twig:LleCruditUi:Button type="submit" variant="danger">Delete</twig:LleCruditUi:Button>
</form>
```

Or give the address to `data-crudit-post`: Crudit sends the form with the token, without confirmation.

```twig
<twig:LleCruditUi:Button variant="danger" data-crudit-post="{{ path('app_crudit_order_delete', {id: order.id}) }}">Delete</twig:LleCruditUi:Button>
```

### Your own actions

`DeleteAction` is sent in POST. For another action, call `setMethod('POST')`, with or without `setConfirmModal(true)`:

```php
ItemAction::new('action.archive', $this->getPath('archive'))->setMethod('POST');
```

Its route accepts POST and checks the token (below). The action is a button, sent in the current tab: its `target` has no
effect. `setMethod()` has no effect on a batch action.

### Override of a route

When you override `delete` (or write a route of your own), declare `methods: ['POST']` and check the token before
changing anything:

```php
#[Route('/delete/{id}', methods: ['POST'])]
public function delete(Request $request): Response
{
    $this->denyAccessUnlessCsrfValid($request);

    // ...
}
```

`denyAccessUnlessCsrfValid()` reads the field `_token`, or else the header `X-CSRF-Token`, and checks the token `crudit`.
