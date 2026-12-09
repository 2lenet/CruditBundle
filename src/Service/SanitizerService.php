<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Service;

use Lle\CruditBundle\Contracts\SanitizerInterface;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Cleans the HTML typed in a rich text (RichTextType), written in Markdown (MarkdownType), and shown (the `sanitize`
 * filter, the fields CKEditorField and MarkdownField): HtmlSanitizer of Symfony with a short list of elements, the
 * one the editor of CruditUiBundle writes (p, h2 to h4, strong, em, u, span, a, blockquote, ul, ol, li, br) plus what a
 * Markdown text gives (headings, code, pre, hr). No attribute but the href of a link (http, https, mailto, tel, or a
 * relative address, but not one that starts with two slashes or a backslash: LinkAttributeSanitizer; the
 * images, relative or not, are not in the list), which gets rel="noopener noreferrer", and the `style` of the editor (StyleAttributeSanitizer: the
 * colours, the size and the alignment it writes, no other declaration). A project adds elements with `lle_crudit.sanitizer.extra_elements`
 * (name of the element => its attributes, added to those of the bundle: the href of `a`, the style of the editor's
 * elements), or gives its own SanitizerInterface.
 */
class SanitizerService implements SanitizerInterface
{
    public const array ELEMENTS = [
        'p', 'br', 'strong', 'em', 'b', 'i', 'u', 's', 'span', 'blockquote', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'code', 'pre', 'hr',
    ];

    public const array LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    private ?HtmlSanitizerInterface $sanitizer = null;

    /**
     * @param array<string, list<string>> $extraElements element => the attributes it may keep
     */
    public function __construct(private readonly array $extraElements = [])
    {
    }

    public function sanitize(?string $dirtyHtml = ''): string
    {
        if (null === $dirtyHtml || '' === trim($dirtyHtml)) {
            return '';
        }

        return $this->sanitizer()->sanitize($dirtyHtml);
    }

    private function sanitizer(): HtmlSanitizerInterface
    {
        if (null === $this->sanitizer) {
            $config = new HtmlSanitizerConfig();
            foreach (self::ELEMENTS as $element) {
                $config = $config->allowElement($element);
            }
            // allowElement() replaces the attributes of an element: the project's ones come first, merged with those of
            // the bundle (the href of a link), and the style is given afterwards
            $extra = $this->extraElements;
            $extra['a'] = array_values(array_unique(['href', ...($extra['a'] ?? [])]));
            foreach ($extra as $element => $attributes) {
                $config = $config->allowElement((string) $element, $attributes);
            }
            $config = $config
                // One call: allowAttribute() takes the attribute away from the elements that are not in its list
                ->allowAttribute('style', [...StyleAttributeSanitizer::SPAN, ...StyleAttributeSanitizer::BLOCKS])
                ->withAttributeSanitizer(new StyleAttributeSanitizer())
                ->withAttributeSanitizer(new LinkAttributeSanitizer())
                ->allowLinkSchemes(self::LINK_SCHEMES)
                ->allowRelativeLinks()
                ->forceAttribute('a', 'rel', 'noopener noreferrer');
            $this->sanitizer = new HtmlSanitizer($config);
        }

        return $this->sanitizer;
    }
}
