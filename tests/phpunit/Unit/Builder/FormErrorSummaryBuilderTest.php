<?php

declare(strict_types=1);

namespace phpunit\Unit\Builder;

use Lle\CruditBundle\Builder\FormErrorSummaryBuilder;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The summary of the errors of a form (lot 3.2.d): one entry per message, in the order of the page, with the id of the
 * field to link to.
 */
class FormErrorSummaryBuilderTest extends TypeTestCase
{
    private function builder(string $entry = '%label%: %message%'): FormErrorSummaryBuilder
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id, array $parameters = []): string => match ($id) {
                'crudit.form.collection_line' => 'Line ' . $parameters['%position%'],
                'crudit.form.error_entry' => strtr($entry, $parameters),
                default => strtr($id, $parameters),
            },
        );

        return new FormErrorSummaryBuilder($translator);
    }

    private function form(): FormInterface
    {
        return $this->factory->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('name', TextType::class, ['label' => 'Name'])
            ->add('email', EmailType::class, ['label' => 'E-mail'])
            ->add('nickname', TextType::class, ['label' => false, 'attr' => ['aria-label' => 'Nickname']])
            ->add('phone_number', TextType::class, ['label' => null])
            ->getForm();
    }

    public function testAFormWithoutErrorHasNoEntry(): void
    {
        self::assertSame([], $this->builder()->build($this->form()->createView()));
    }

    public function testOneEntryPerMessageNamesTheFieldAndLinksToIt(): void
    {
        $form = $this->form();
        $form->get('name')->addError(new FormError('Too short'));
        $form->get('name')->addError(new FormError('Forbidden'));
        $form->get('email')->addError(new FormError('Not an e-mail'));

        self::assertSame([
            ['message' => 'Name: Too short', 'target' => 'form_name'],
            ['message' => 'Name: Forbidden', 'target' => 'form_name'],
            ['message' => 'E-mail: Not an e-mail', 'target' => 'form_email'],
        ], $this->builder()->build($form->createView()));
    }

    public function testThePunctuationBetweenTheNameAndTheMessageIsTheTranslations(): void
    {
        $form = $this->form();
        $form->get('name')->addError(new FormError('Trop court'));
        // The real French translation: a no-break space before the colon (it never wraps alone on a line)
        $translations = Yaml::parseFile(__DIR__ . '/../../../../src/Resources/translations/LleCruditBundle.fr.yaml');
        $format = $translations['crudit']['form']['error_entry'];

        self::assertSame("%label%\u{00A0}: %message%", $format);
        self::assertSame(
            [['message' => "Name\u{00A0}: Trop court", 'target' => 'form_name']],
            $this->builder($format)->build($form->createView()),
        );
    }

    public function testTheErrorsOfTheWholeFormComeFirstWithoutLink(): void
    {
        $form = $this->form();
        $form->get('name')->addError(new FormError('Too short'));
        $form->addError(new FormError('The dates do not match'));

        $entries = $this->builder()->build($form->createView());

        self::assertSame(['message' => 'The dates do not match', 'target' => null], $entries[0]);
        self::assertSame('form_name', $entries[1]['target']);
    }

    public function testAHiddenLabelFallsBackToTheAriaLabelThenToTheName(): void
    {
        $form = $this->form();
        $form->get('nickname')->addError(new FormError('Taken'));
        $form->get('phone_number')->addError(new FormError('Invalid'));

        self::assertSame(
            ['Nickname: Taken', 'Phone number: Invalid'],
            array_column($this->builder()->build($form->createView()), 'message'),
        );
    }

    public function testASubFormIsFlattenedAndItsOwnErrorsPointToItsFirstField(): void
    {
        $form = $this->factory->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('address', FormType::class, ['data_class' => null, 'label' => 'Address', 'error_bubbling' => false])
            ->getForm();
        $form->get('address')->add('street', TextType::class, ['label' => 'Street']);
        $form->get('address')->add('city', TextType::class, ['label' => 'City']);
        $form->get('address')->addError(new FormError('Unknown address'));
        $form->get('address')->get('city')->addError(new FormError('Required'));

        self::assertSame([
            ['message' => 'Unknown address', 'target' => 'form_address_street'],
            ['message' => 'City: Required', 'target' => 'form_address_city'],
        ], $this->builder()->build($form->createView()));
    }

    public function testACompoundWidgetLinksToItsFirstInput(): void
    {
        $form = $this->factory->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('born', \Symfony\Component\Form\Extension\Core\Type\DateType::class, ['label' => 'Born', 'widget' => 'choice', 'error_bubbling' => false])
            ->getForm();
        $form->get('born')->addError(new FormError('Invalid date'));

        $entries = $this->builder()->build($form->createView());

        self::assertSame('Born: Invalid date', $entries[0]['message']);
        self::assertSame('form_born_year', $entries[0]['target'], 'the first select, not the container');
    }

    public function testACollectionNamesEachLineByItsPosition(): void
    {
        $form = $this->factory->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('items', CollectionType::class, [
                'label' => 'Items',
                'entry_type' => TextType::class,
                'entry_options' => ['label' => 'Item'],
                'allow_add' => true,
                'error_bubbling' => false,
                'data' => ['a', 'b'],
            ])
            ->getForm();
        $form->get('items')->get('1')->addError(new FormError('Required'));
        $form->get('items')->addError(new FormError('At least 3 items'));

        self::assertSame([
            ['message' => 'Items: At least 3 items', 'target' => 'form_items_0'],
            ['message' => 'Items – Line 2: Required', 'target' => 'form_items_1'],
        ], $this->builder()->build($form->createView()));
    }

    public function testAnErrorOfTheTokenOrOfAHiddenFieldBubblesToTheFormAndIsShownWithoutLink(): void
    {
        $form = $this->factory->createBuilder(FormType::class, null, ['data_class' => null])
            ->add('_token', \Symfony\Component\Form\Extension\Core\Type\HiddenType::class)
            ->getForm();
        $form->get('_token')->addError(new FormError('Invalid token'));

        self::assertSame(
            [['message' => 'Invalid token', 'target' => null]],
            $this->builder()->build($form->createView()),
        );
    }
}
