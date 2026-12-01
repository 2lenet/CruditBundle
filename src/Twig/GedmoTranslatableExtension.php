<?php

namespace Lle\CruditBundle\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class GedmoTranslatableExtension extends AbstractExtension
{
    public function __construct(
        private string $defaultLocale,
        private TranslatorInterface $translator,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('crudit_gedmo_default_locale_helper', [$this, 'getDefaultLocaleHelper']),
        ];
    }

    /**
     * @param string|null $locale the locale required, the default one when not given
     */
    public function getDefaultLocaleHelper(?string $locale = null): string
    {
        $locale ??= $this->defaultLocale;
        $localeName = ucfirst(\Locale::getDisplayLanguage($locale, $locale));
        $prefix = $this->translator->trans(
            'crudit.gedmo_translatable.default_locale_helper',
            [],
            'LleCruditBundle'
        );

        return $prefix . ' ' . $localeName;
    }
}
