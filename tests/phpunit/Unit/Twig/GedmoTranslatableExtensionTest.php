<?php

declare(strict_types=1);

namespace phpunit\Unit\Twig;

use Lle\CruditBundle\Twig\GedmoTranslatableExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The help of a required translated field: the language required, the default one, else the one given (the first
 * locale when the default one is not enabled), named in the language of the page, as the tabs.
 */
class GedmoTranslatableExtensionTest extends TestCase
{
    public function testTheLanguageRequired(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Data is always required for the following language:');
        $translator->method('getLocale')->willReturn('en');
        $extension = new GedmoTranslatableExtension('fr', $translator);

        self::assertSame('Data is always required for the following language: French', $extension->getDefaultLocaleHelper());
        self::assertSame('Data is always required for the following language: English', $extension->getDefaultLocaleHelper('en'));
    }
}
