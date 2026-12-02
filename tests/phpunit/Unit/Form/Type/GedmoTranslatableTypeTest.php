<?php

declare(strict_types=1);

namespace phpunit\Unit\Form\Type;

use Lle\CruditBundle\Form\Type\GedmoTranslatableType;
use Lle\CruditBundle\Service\GedmoTranslatableFieldManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;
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

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function requiredLocales(): iterable
    {
        yield 'the default locale' => ['fr', ['en', 'fr', 'de'], 'fr'];
        // Else a required field would accept an empty value
        yield 'not enabled: the first locale' => ['fr', ['en', 'de'], 'en'];
    }

    /**
     * @param list<string> $enabled
     */
    #[DataProvider('requiredLocales')]
    public function testARequiredFieldRequiresOneLocale(string $default, array $enabled, string $requiredLocale): void
    {
        $type = new GedmoTranslatableType($default, $enabled, $this->createStub(GedmoTranslatableFieldManager::class), $this->createStub(TranslatorInterface::class));
        // In a form of an entity, as in Crudit: its view reads the translations of the entity
        $form = Forms::createFormFactoryBuilder()->addType($type)
            ->addExtension(new ValidatorExtension(Validation::createValidator()))->getFormFactory()
            ->createBuilder(FormType::class, new \stdClass())
            ->add('name', GedmoTranslatableType::class, ['required' => true])
            ->getForm()->get('name');

        foreach ($enabled as $locale) {
            $options = $form->get($locale)->getConfig()->getOptions();
            $notBlank = array_filter($options['constraints'], static fn (object $constraint) => $constraint instanceof NotBlank);
            self::assertSame($locale === $requiredLocale, $options['required'], $locale);
            self::assertCount($locale === $requiredLocale ? 1 : 0, $notBlank, $locale);
        }
        self::assertSame($requiredLocale, $form->getParent()?->createView()['name']->vars['labellocale']);
    }
}
