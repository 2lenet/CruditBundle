## Tags

The brick of tags shows, on a record, toggle buttons that link a tag to the record or unlink it at once, without a
form: "Lift", "Asbestos area"… A tag of the record is pressed (solid border, check), a free one is not (dashed border,
"+"). A click shows the new state at once and sends it to a route of your project; if the route refuses, the tag is
put back as it was and a toast gives the error. Each change is announced to assistive technologies.

### The brick

Put a `TagConfig` in a tab of the record (`getTabs()`), with the datasource that gives the tags and the route that
saves them:

```php
use Lle\CruditBundle\Brick\TagBrick\TagConfig;

public function getTabs(): array
{
    return [
        'tab.tags' => TagConfig::new($this->getDatasource(), 'app_crudit_refuge_tag'),
    ];
}
```

Two more arguments, optional: the role to change the tags, and the method of the datasource that gives them
(`getTags()` by default):

```php
TagConfig::new($this->getDatasource(), 'app_crudit_refuge_tag', 'ROLE_REFUGE_TAG', 'getSpecialTags');
```

Without the role, only the tags of the record are shown, as badges that cannot be clicked ("No tag." when there are
none).

Enable the controller `tags` of `@2lenet/crudit-bundle` in your `assets/controllers.json`:

```json
"tags": {"enabled": true, "fetch": "eager"}
```

### The tags: the datasource

The method returns an array with 2 keys: `tags`, every tag that may be chosen, and `currentTags`, the tags of the
record. A tag is an object with an `id` (read by its getter) and a label (`__toString()`). A tag of `currentTags` is
the same object as in `tags`, or one with the same `id`.

```php
public function getTags(object $resource): iterable
{
    $tags = $this->entityManager->getRepository(Tag::class)->findAll();

    return ['tags' => $tags, 'currentTags' => $resource->getTags()];
}
```

Grouped, the key is the label of the group (shown above its tags, it names them for assistive technologies). Tags
without a group may come with the groups: they are shown together, where the first of them is. A group under the
key `''` is taken as tags without a group (a group needs a label to be named).

```php
public function getTags(object $resource): iterable
{
    $groups = [];
    foreach ($this->entityManager->getRepository(Tag::class)->findAll() as $tag) {
        $category = $tag->getCategory();
        if (null === $category) {
            // Without a category: without a group
            $groups[] = $tag;
        } else {
            $groups[(string) $category][] = $tag;
        }
    }

    return ['tags' => $groups, 'currentTags' => $resource->getTags()];
}
```

### The route

The route has 2 parameters, `id` (the record) and `tag` (the id of the tag clicked). It is called in **POST**, with
2 fields:

- `_token`: the CSRF token `crudit_tag` (`TagConfig::TOKEN_ID`). Check it: the route changes data.
- `active`: `1` to link the tag, `0` to unlink it. Use it rather than switching the tag: a record open in two tabs of
  the browser would otherwise switch it the wrong way.

A 2xx answer is a success (its body is not read), but not a redirect: a session that has expired, sent to the login
page, is a failure. Any other answer puts the tag back as it was; the `message` of a JSON body is added to the toast.

Only the tag clicked changes in the page: the counter of the tab (`setCount()`) and another brick of tags of the
record show the saved state at the next load.

```php
use Lle\CruditBundle\Brick\TagBrick\TagConfig;

#[IsGranted('ROLE_REFUGE_TAG')]
#[Route('/tag/{id}/{tag}', name: 'app_crudit_refuge_tag', methods: ['POST'])]
public function tag(Request $request, Refuge $refuge, Tag $tag): JsonResponse
{
    if (!$this->isCsrfTokenValid(TagConfig::TOKEN_ID, $request->request->getString('_token'))) {
        return new JsonResponse(['message' => 'The page has expired, reload it.'], 403);
    }

    if ($request->request->getBoolean('active')) {
        $refuge->addTag($tag);
    } else {
        $refuge->removeTag($tag);
    }
    $this->em->flush();

    return new JsonResponse();
}
```

Give the route the same role as `editRole`: the role of the brick only hides the buttons.

### Templates

`@LleCrudit/brick/tag/index.html.twig` has the block `group_tags` (a group: `group.label`, `group.tags`) and
`_tag.html.twig` the block `tag` (a tag: `tag.id`, `tag.label`, `tag.active`, `tag.url`; `editable` says whether it
is a button). The data of the view: `groups`, `editable`, `token`, `title`.
