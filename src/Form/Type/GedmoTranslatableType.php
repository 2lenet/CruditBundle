<?php

/**
 *  This file is part of the Lego project.
 *
 *   (c) Joris Saenger <joris.saenger@gmail.com>
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 */

namespace Lle\CruditBundle\Form\Type;

use Lle\CruditBundle\Service\GedmoTranslatableFieldManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType as ParentType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A field translated with Gedmo: one input per enabled locale, the default locale first, rendered as tabs by the
 * template of CruditUiBundle (form/_translatable.html.twig). A required field must be filled in the default locale, or
 * in the first one when the default locale is not enabled (NotBlank, checked by the server); the other locales are
 * optional. fields_options: options given to each input
 * (attr.maxlength, constraints…), except label, required and lang, set by the type. Errors of the field itself are shown
 * under it (error_bubbling false).
 */
class GedmoTranslatableType extends AbstractType
{
    protected GedmoTranslatableFieldManager $translatablefieldmanager;
    /** @var string[] */
    private array $locales;
    private string $defaultLocale;
    private TranslatorInterface $translator;

    //the 2eme argument is best if $locales
    public function __construct(
        string $defaultLocale,
        array $locales,
        GedmoTranslatableFieldManager $translatableFieldManager,
        TranslatorInterface $translator,
    ) {
        $this->defaultLocale = $defaultLocale;
        $locales = (\count($locales) < 1) ? ['fr', 'en', 'de'] : $locales;
        // The default locale first when it is enabled: its tab is the one shown, its input the one pointed by the label of
        // the field. Not added when it is not enabled: the locales stay as given, as in the 1.x.
        $locales = array_values(array_unique($locales));
        $this->locales = \in_array($defaultLocale, $locales, true)
            ? [$defaultLocale, ...array_values(array_diff($locales, [$defaultLocale]))]
            : $locales;
        $this->translatablefieldmanager = $translatableFieldManager;
        $this->translator = $translator;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fieldName = $builder->getName();
        $locales = $this->locales;
        $defaultLocale = $this->defaultLocale;
        $requiredLocale = $this->requiredLocale();
        $builder->addEventListener(
            FormEvents::PRE_SET_DATA,
            function (FormEvent $event) use ($locales, $options, $requiredLocale) {
                $form = $event->getForm();
                foreach ($locales as $locale) {
                    $required = $requiredLocale === $locale && $options['required'];
                    $fieldOptions = $options['fields_options'];
                    $fieldOptions['label'] = false;
                    $fieldOptions['required'] = $required;
                    $fieldOptions['attr'] = ['lang' => str_replace('_', '-', $locale)] + ($fieldOptions['attr'] ?? []);
                    if ($required) {
                        // A single constraint is allowed by Symfony: a list of it, not its properties
                        $constraints = $fieldOptions['constraints'] ?? [];
                        $fieldOptions['constraints'] = [
                            ...(\is_array($constraints) ? $constraints : [$constraints]),
                            // Translated here, in the locale of the request when the form is built: NotBlank gives no
                            // parameter %language% to the translator of the validator (translating it again does nothing)
                            new NotBlank(message: $this->translator->trans(
                                'crudit.gedmo_translatable.required',
                                // As written in a sentence: "français", "English"
                                ['%language%' => \Locale::getDisplayLanguage($locale, $this->translator->getLocale())],
                                'validators'
                            )),
                        ];
                    }
                    $form->add($locale, $options['fields_class'], $fieldOptions);
                }
            }
        );
        // submit
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($locales, $defaultLocale) {
            /** @var FormInterface $form */
            $form = $event->getForm();
            $this->translatablefieldmanager->persistTranslations($form, $locales, $defaultLocale);
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $translatedFieldValues = $this->translatablefieldmanager->getTranslatedFields(
            $form->getParent()?->getData(),
            $form->getName(),
            $this->defaultLocale
        );
        // set form field data (translations)
        foreach ($this->locales as $locale) {
            if (!isset($translatedFieldValues[$locale])) {
                continue;
            }
            if (!$form->isSubmitted()) {
                $form->get($locale)->setData($translatedFieldValues[$locale]);
            }
        }
        // template vars: the locales (the default one first) and the name of each in the language of the page
        $view->vars['locales'] = $this->locales;
        $view->vars['defaultlocale'] = $this->defaultLocale;
        // The input pointed by the label of the field, the one required
        $view->vars['labellocale'] = $this->requiredLocale();
        $view->vars['tablabels'] = $this->getTabLabels();
    }

    public function getParent(): string
    {
        return ParentType::class;
    }

    public function getName(): string
    {
        return 'crudit_gedmo_translatable';
    }

    public function getBlockPrefix(): string
    {
        return 'crudit_gedmo_translatable';
    }

    /**
     * The locale filled when the field is required, pointed by its label: the default one, else the first one when the
     * default locale is not enabled (a required field would otherwise accept an empty value).
     */
    private function requiredLocale(): string
    {
        return \in_array($this->defaultLocale, $this->locales, true) ? $this->defaultLocale : $this->locales[0];
    }

    /**
     * @return array<string, string>
     */
    private function getTabLabels(): array
    {
        $tabLabels = [];
        foreach ($this->locales as $locale) {
            $tabLabels[$locale] = $this->languageName($locale);
        }

        return $tabLabels;
    }

    private function languageName(string $locale): string
    {
        $name = \Locale::getDisplayLanguage($locale, $this->translator->getLocale());

        return '' === $name ? $locale : mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => true,
            'mapped' => false,
            'required' => false,
            'by_reference' => false,
            // Its errors under the field (the row shows form_errors(form)), not at the top of the form
            'error_bubbling' => false,
            'fields_class' => TextType::class,
            'fields_options' => [],
        ]);
        $resolver->setAllowedTypes('fields_options', 'array');
    }
}
