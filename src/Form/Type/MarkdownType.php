<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Form\Type;

use Lle\CruditBundle\Controller\MarkdownPreviewController;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Markdown text, stored as typed (replaces the EasyMDE editor). The widget of CruditUiBundle (form/_markdown.html.twig,
 * controller markdown-editor) is a toolbar and a preview around the textarea, which stays the field of the form and shows the
 * Markdown itself: without JavaScript it is a text area, which works. The preview comes from the server
 * (MarkdownPreviewController: the HTML the page shows for this text); without the route, or with `preview` false, the
 * editor has no preview tool.
 *
 * The text is kept as it is typed: it is not cleaned when sent (HtmlSanitizer would write `&gt;` for the `>` of a quote and
 * `&amp;` for an `&`, which would change the Markdown). It is cleaned each time it is shown, by the field and by the preview.
 *
 * Options: `tools` (the tools and their order, "|" separates: undo, redo, style (normal, title, subtitle, small title), bold,
 * italic, link, quote, code, bulleted-list, numbered-list, outdent, indent, preview; null: all of them), `preview` (false: no preview tool), and those of a textarea
 * (the height is `attr.rows`, 8 by default).
 */
class MarkdownType extends AbstractType
{
    public const array TOOLS = ['undo', 'redo', 'style', 'bold', 'italic', 'link', 'quote', 'code', 'bulleted-list', 'numbered-list', 'outdent', 'indent', 'preview'];

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'tools' => null,
            'preview' => true,
        ]);
        $resolver->setAllowedTypes('tools', ['null', 'string[]']);
        $resolver->setAllowedTypes('preview', 'bool');
        $resolver->setAllowedValues('tools', static function (?array $tools): bool {
            return null === $tools || [] === array_diff($tools, [...self::TOOLS, '|']);
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $tools = $options['tools'] ?? [
            'undo', 'redo', '|', 'style', '|', 'bold', 'italic', '|', 'link', 'quote', 'code', '|', 'bulleted-list', 'numbered-list', 'outdent', 'indent', '|', 'preview',
        ];
        $previewUrl = null;
        if ($options['preview']) {
            try {
                $previewUrl = $this->urlGenerator->generate('lle_crudit_markdown_preview');
            } catch (RouteNotFoundException) {
                // The project has not imported the routes of the bundle: no preview
            }
        }
        if (null === $previewUrl) {
            $tools = array_values(array_filter($tools, static fn (string $tool): bool => 'preview' !== $tool));
        }
        $view->vars['crudit_markdown_tools'] = $tools;
        $view->vars['crudit_markdown_preview_url'] = $previewUrl;
        $view->vars['crudit_markdown_preview_token'] = null === $previewUrl ? null : $this->csrfTokenManager->getToken(MarkdownPreviewController::TOKEN_ID)->getValue();
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'crudit_markdown';
    }
}
