<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Service;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The `style` attribute of the rich text editor, and nothing else: on a span `color` and `background-color` (a colour as
 * #rrggbb, #rgb or rgb()), `font-size` (one of the sizes of the editor, in em), on a paragraph, a heading, an item or a
 * quote `text-align` (left, center, right, justify). Anything else, a value that is not one of those (a name, `url()`,
 * `expression()`…), is dropped; what is kept is written the way the editor writes it (lower case, #rrggbb, no space), so
 * that what the server sends back is what the editor sent. No declaration left: no attribute.
 */
final class StyleAttributeSanitizer implements AttributeSanitizerInterface
{
    public const array SPAN = ['span'];

    public const array BLOCKS = ['p', 'h2', 'h3', 'h4', 'li', 'blockquote'];

    public const array SIZES = ['0.7em', '0.85em', '1.25em', '1.5em', '1.75em', '2em'];

    /** The declarations kept, in the order they are written */
    public const array ORDER = ['color', 'background-color', 'font-size', 'text-align'];

    public const array ALIGNS = ['left', 'center', 'right', 'justify'];

    public function getSupportedElements(): array
    {
        return [...self::SPAN, ...self::BLOCKS];
    }

    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $kept = [];
        foreach (explode(';', $value) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (2 !== \count($parts)) {
                continue;
            }
            $name = strtolower(trim($parts[0]));
            $content = strtolower(trim(preg_replace('/\s*!important\s*$/i', '', $parts[1]) ?? ''));
            if (\in_array($element, self::SPAN, true)) {
                if ('color' === $name || 'background-color' === $name) {
                    $colour = self::colour($content);
                    if (null !== $colour) {
                        $kept[$name] = $colour;
                    }
                } elseif ('font-size' === $name && \in_array($content, self::SIZES, true)) {
                    $kept[$name] = $content;
                }
            } elseif ('text-align' === $name && \in_array($content, self::ALIGNS, true)) {
                $kept[$name] = $content;
            }
        }
        if ([] === $kept) {
            return null;
        }
        $declarations = [];
        foreach (self::ORDER as $name) {
            if (isset($kept[$name])) {
                $declarations[] = $name . ':' . $kept[$name];
            }
        }

        return implode(';', $declarations);
    }

    /**
     * #rrggbb of a colour written #rgb, #rrggbb, rgb(r, g, b) or rgba(r, g, b, 1); null for anything else.
     */
    public static function colour(string $value): ?string
    {
        if (1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        if (1 === preg_match('/^#[0-9a-f]{6}$/', $value)) {
            return $value;
        }
        if (1 === preg_match('/^rgba?\(\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*[, ]\s*(\d{1,3})\s*(?:[,\/]\s*(\d*\.?\d+%?)\s*)?\)$/', $value, $m)) {
            $alpha = $m[4] ?? null;
            if ($m[1] > 255 || $m[2] > 255 || $m[3] > 255) {
                return null;
            }
            if (null !== $alpha && (str_ends_with($alpha, '%') ? (float) $alpha < 100 : (float) $alpha < 1)) {
                return null;
            }

            return \sprintf('#%02x%02x%02x', (int) $m[1], (int) $m[2], (int) $m[3]);
        }

        return null;
    }
}
