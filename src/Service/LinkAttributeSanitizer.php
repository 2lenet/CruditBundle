<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Service;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The href of a link, before the checks of Symfony (schemes, relative addresses): an address that starts with two
 * slashes (`//example.org`) has no scheme, so Symfony takes it for an address of the site, but the browser takes it for
 * another site. Same with a backslash (`/\example.org`), which the browsers read as a slash. The editor of CruditUiBundle
 * (utils/html.js, normalizeUrl) refuses them too.
 */
final class LinkAttributeSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return ['a'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['href'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        // The browsers drop the tabs and line breaks of an address and the spaces around it
        $address = preg_replace('/[\t\r\n]/', '', trim($value)) ?? '';

        return 1 === preg_match('#^[/\\\\]{2}|^/\\\\#', $address) || str_contains($address, '\\') ? null : $value;
    }
}
