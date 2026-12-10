<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Form\Type;

use Lle\CruditBundle\Controller\MarkdownPreviewController;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Markdown text, stored as typed (replaces the EasyMDE editor). The widget of CruditUiBundle (form/_markdown.html.twig,
 * controller markdown-editor) is a toolbar and a preview around the textarea, which stays the field of the form and
 * shows the Markdown itself: without JavaScript it is a text area, which works. The preview comes from the server
 * (MarkdownPreviewController: the HTML the page shows for this text); without the route, without a session to keep
 * its CSRF token, or with `preview` false, the editor has no preview tool.
 *
 * The text is kept as it is typed: it is not cleaned when sent (HtmlSanitizer would write `&gt;` for the `>` of a quote
 * and `&amp;` for an `&`, which would change the Markdown). It is cleaned each time it is shown, by the field and by
 * the preview: any other display of the text must go through the `sanitize` filter.
 *
 * Options: `tools` (the tools and their order, "|" separates the groups; at least one tool; null: DEFAULT_TOOLS), see
 * TOOLS for their names (`style`: normal, title, subtitle, small title), `preview` (false: no preview tool), and those
 * of a textarea (the height is `attr.rows`, 8 by default).
 */
class MarkdownType extends AbstractType
{
    public const array TOOLS = [
        'undo', 'redo', 'style', 'bold', 'italic', 'link', 'quote', 'code', 'bulleted-list', 'numbered-list', 'outdent',
        'indent', 'preview',
    ];

    public const array DEFAULT_TOOLS = [
        'undo', 'redo', '|', 'style', '|', 'bold', 'italic', '|', 'link', 'quote', 'code', '|', 'bulleted-list',
        'numbered-list', 'outdent', 'indent', '|', 'preview',
    ];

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
            // Known tools only, and at least one: [] or ['|'] would be an empty toolbar
            return null === $tools
                || ([] === array_diff($tools, [...self::TOOLS, '|']) && [] !== array_diff($tools, ['|']));
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $tools = $options['tools'] ?? self::DEFAULT_TOOLS;
        $previewUrl = $previewToken = null;
        if ($options['preview']) {
            try {
                // Both or none: the URL is only kept once the token is there
                $url = $this->urlGenerator->generate('lle_crudit_markdown_preview');
                $previewToken = $this->csrfTokenManager->getToken(MarkdownPreviewController::TOKEN_ID)->getValue();
                $previewUrl = $url;
            } catch (RouteNotFoundException) {
                // The project has not imported the routes of the bundle: no preview
            } catch (SessionNotFoundException) {
                // No session to keep the token (stateless firewall, command, mail): no preview
            }
        }
        if (null === $previewUrl) {
            $tools = array_values(array_filter($tools, static fn (string $tool): bool => 'preview' !== $tool));
        }
        $view->vars['crudit_markdown_tools'] = $tools;
        $view->vars['crudit_markdown_preview_url'] = $previewUrl;
        $view->vars['crudit_markdown_preview_token'] = $previewToken;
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
