<?php

declare(strict_types=1);

namespace phpunit\Unit\Form\Type;

use Lle\CruditBundle\Form\Type\GedmoTranslatableType;
use Lle\CruditBundle\Service\GedmoTranslatableFieldManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class GedmoTranslatableTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function locales(): iterable
    {
        yield 'the default locale first' => ['en', ['fr', 'en', 'de'], ['en', 'fr', 'de']];
        yield 'already first' => ['fr', ['fr', 'en'], ['fr', 'en']];
        yield 'not enabled: not added, as the 1.x' => ['fr', ['en', 'de'], ['en', 'de']];
        yield 'none enabled: fr, en, de' => ['en', [], ['en', 'fr', 'de']];
        yield 'a locale twice' => ['fr', ['en', 'fr', 'en'], ['fr', 'en']];
    }

    /**
     * @param list<string> $enabled
     * @param list<string> $expected
     */
    #[DataProvider('locales')]
    public function testTheLocales(string $default, array $enabled, array $expected): void
    {
        $type = new GedmoTranslatableType($default, $enabled, $this->createStub(GedmoTranslatableFieldManager::class), $this->createStub(TranslatorInterface::class));

        self::assertSame($expected, (new \ReflectionProperty($type, 'locales'))->getValue($type));
    }
}
