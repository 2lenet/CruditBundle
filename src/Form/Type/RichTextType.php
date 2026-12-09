<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Form\Type;

use Lle\CruditBundle\Contracts\SanitizerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Rich text, stored as HTML (replaces CKEditorType, and FOSCKEditorBundle). The widget of CruditUiBundle
 * (form/_rich_text.html.twig, controller rich-text) is a toolbar and an editing area for the HTML of a textarea, which
 * stays the field of the form: without JavaScript it is a text area of HTML.
 *
 * What is sent is cleaned by SanitizerInterface (HtmlSanitizer: p, h2 to h4, strong, em, u, span with its `style`, a, blockquote, ul, ol, li, br,
 * and what `lle_crudit.sanitizer.extra_elements` adds), the same list as the editor of the browser; an empty text (also
 * <p><br></p>) is null, and a text sent as it was read is not cleaned (the old HTML stays until it is changed). Options: `tools` (the tools and their order, "|" separates: undo, redo, style (normal, title, subtitle, small
 * title), size, bold, italic, underline, color, background, align-left, align-center, align-right, align-justify, link, quote, bulleted-list, numbered-list, outdent, indent;
 * null: all of them), `colors` and `backgrounds` (the palettes of the colour of the text and of its background: the name of a
 * colour => its #rrggbb; null: those of CruditUiBundle; a name that is not translated is shown as it is), and those of a
 * textarea (the height is `attr.rows`, 8 by default).
 */
class RichTextType extends AbstractType
{
    public const array TOOLS = [
        'undo', 'redo', 'style', 'size', 'bold', 'italic', 'underline', 'color', 'background', 'align-left', 'align-center',
        'align-right', 'align-justify', 'link', 'quote', 'bulleted-list', 'numbered-list', 'outdent', 'indent',
    ];

    /** The elements that can hold nothing: a text made of them alone is empty */
    private const array EMPTY_TAGS = ['p', 'br', 'span', 'strong', 'em', 'b', 'i', 'u', 's', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'ul', 'ol', 'li'];

    public function __construct(private readonly SanitizerInterface $sanitizer)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'tools' => null,
            'colors' => null,
            'backgrounds' => null,
            'required' => false,
        ]);
        $resolver->setAllowedTypes('tools', ['null', 'string[]']);
        foreach (['colors', 'backgrounds'] as $palette) {
            $resolver->setAllowedTypes($palette, ['null', 'string[]']);
            $resolver->setAllowedValues($palette, static function (?array $colours): bool {
                return null === $colours || [] === array_filter($colours, static fn (string $hex): bool => 1 !== preg_match('/^#[0-9a-f]{6}$/i', $hex));
            });
        }
        $resolver->setAllowedValues('tools', static function (?array $tools): bool {
            return null === $tools || [] === array_diff($tools, [...self::TOOLS, '|']);
        });
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event): void {
            $data = $event->getData();
            if (!\is_string($data)) {
                return;
            }
            // A text sent as it was read is not cleaned: the old HTML (tables, images, classes of CKEditor) is kept
            // until the user changes the field
            $original = $event->getForm()->getData();
            if (\is_string($original) && $this->lines($original) === $this->lines($data)) {
                $event->setData($original);

                return;
            }
            $clean = $this->sanitizer->sanitize($data);
            $event->setData($this->isBlank($clean) ? '' : $clean);
        });
    }

    // The line breaks of a browser, and the first one that a textarea swallows
    private function lines(string $text): string
    {
        return (string) preg_replace('/^\n/', '', str_replace("\r\n", "\n", $text));
    }

    /**
     * An empty editor sends <p><br></p>: no text and nothing but paragraphs, line breaks and formatting, so no image,
     * rule, code or element added by `extra_elements` (img, iframe…).
     */
    private function isBlank(string $html): bool
    {
        preg_match_all('/<([a-z0-9]+)/i', $html, $tags);
        if ([] !== array_diff(array_map('strtolower', $tags[1]), self::EMPTY_TAGS)) {
            return false;
        }

        return '' === preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['crudit_rich_text_tools'] = $options['tools'];
        $view->vars['crudit_rich_text_colors'] = $options['colors'];
        $view->vars['crudit_rich_text_backgrounds'] = $options['backgrounds'];
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'crudit_rich_text';
    }
}
