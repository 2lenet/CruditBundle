<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Service;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The href of a link, before the checks of Symfony (schemes, relative addresses): an address that starts with two
 * slashes (`//example.org`) or with a backslash (`/\example.org`, the browsers read it as a slash) is refused. Symfony
 * would accept it (it sees a host, and no host is restricted), as it accepts `https://example.org`: this is not a
 * protection, it makes the sanitizer agree with the editor of CruditUiBundle (utils/html.js, normalizeUrl), which
 * refuses them too.
 */
final class LinkAttributeSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): array
    {
        return ['a'];
    }

    public function getSupportedAttributes(): array
    {
        return ['href'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        // The browsers drop the tabs and line breaks of an address and the spaces around it
        $address = preg_replace('/[\t\r\n]/', '', trim($value)) ?? '';

        return 1 === preg_match('#^/{2}#', $address) || str_contains($address, '\\') ? null : $value;
    }
}
