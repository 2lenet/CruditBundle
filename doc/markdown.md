## Markodwn

Crudit support Markdown by providing

- Markdown editor Form Type (`Lle\CruditBundle\Form\Type\MarkdownType`).
- Markdown interpreter for display (`Lle\CruditBundle\Field\MarkdownField`).

### MarkdownType

#### Before

Enable the controller `markdown-editor` of `@2lenet/crudit-ui-bundle` in your `assets/controllers.json` (`fetch: lazy`), and
import the routes of the bundle (`@LleCruditBundle/Resources/config/routes.yaml`): the preview asks the server. Without the
controller the field is a plain textarea of Markdown, which works.

#### Usage

Usage in form builder:

````php
$builder->add('description', MarkdownType::class);
````

The editor is a toolbar (undo, redo, style, bold, italic, link, quote, code, lists, preview) above the textarea, which keeps
the Markdown. The options are `tools` (the tools and their order, `'|'` separates the groups) and `preview` (`false`: no
preview tool). The preview is converted and cleaned by the server, as the field `MarkdownField` shows the text. The text is
saved as it is typed (it is cleaned when it is shown, not when it is sent).

### MarkdownField

#### Before

Make sure these packages are installed

```
composer require twig/markdown-extra twig/extra-bundle league/commonmark
```

#### Usage

Usage in CrudConfig:

````php
$description = Field::new('description')->setType(MarkdownField::class);
````

The rendering in the page will be:
![](img/markdown_interpretor.png)
