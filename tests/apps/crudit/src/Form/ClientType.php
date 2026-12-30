<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Client;
use App\Enum\Priority;
use Lle\CruditBundle\Form\Type\AutocompleteType;
use Lle\CruditBundle\Form\Type\CronExpressionType;
use Lle\CruditBundle\Form\Type\GedmoTranslatableType;
use Lle\CruditBundle\Form\Type\GroupType;
use Lle\CruditBundle\Form\Type\TelephoneType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\PercentType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Vich\UploaderBundle\Form\Type\VichFileType;

/**
 * The form of a client (lot 3.2.a): a section on the 4 columns of the form, then one of 2 columns with a description;
 * a required field with a help and a tooltip, widths (span 2, 3, full; 3 in the section of 2), a switch, choices shown
 * as boxes, a unit; a field with its own autocomplete and a tooltip_html to clean.
 * The base types (lot 3.2.b): a boolean guessed (a switch) and one kept a checkbox, a counter of characters, the format
 * helpers of the 1.x, a telephone, an address, an amount, a colour, a segmented control, a date in lists.
 * The rich types (lot 3.2.c): an entity (a list with search, its choices asked to the route autocomplete), a
 * choice with several answers (a list with search, its choices in the page), a field translated with Gedmo (one tab
 * per locale, required in the default one, at most 255 characters in each), a cron expression, a file of
 * VichUploaderBundle (the client may have one) and collections, not saved: contacts in an order (sortable),
 * languages without.
 */
class ClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('identity', GroupType::class, ['label' => 'Identity', 'mapped' => false])
            ->add('name', null, [
                'help' => 'As on the invoice',
                'empty_data' => '',
                'tooltip' => 'The name of the company, or of the person',
                'constraints' => [new NotBlank(message: 'Enter the name of the client.')],
            ])
            ->add('email', null, [
                'span' => 2,
                'required' => false,
                'attr' => ['autocomplete' => 'email', 'class' => 'crudit-email-format'], // its own autocomplete, not the new-password of the form
                'tooltip_html' => '<strong>Work</strong> address<script>alert(1)</script><em onclick="alert(1)">only</em>',
            ])
            ->add('progress', PercentType::class, ['type' => 'integer', 'required' => false, 'span' => 3])
            ->add('contact', GroupType::class, ['label' => 'Contact', 'description' => 'How to reach the client', 'columns' => 2, 'mapped' => false])
            ->add('active', null, ['required' => false]) // a boolean guessed: a switch
            ->add('channels', ChoiceType::class, [
                'choices' => ['client.channel.email' => 'email', 'client.channel.phone' => 'phone'],
                'expanded' => true,
                'multiple' => true,
                'required' => false,
                'span' => 3, // wider than its section of 2 columns: the whole line
            ])
            ->add('notes', TextareaType::class, ['required' => false, 'span' => 'full', 'attr' => ['maxlength' => 80]])
            ->add('details', GroupType::class, ['label' => 'Details', 'mapped' => false])
            ->add('phone', TelephoneType::class, ['required' => false, 'span' => 2])
            ->add('website', UrlType::class, ['required' => false, 'default_protocol' => null, 'attr' => ['class' => 'crudit-lower-format', 'maxlength' => 255], 'span' => 2, 'counter' => true])
            ->add('ip', TextType::class, ['label' => 'IP address', 'mapped' => false, 'required' => false, 'attr' => ['class' => 'crudit-ip-format']]) // format helper of the 1.x
            ->add('amount', MoneyType::class, ['required' => false, 'input' => 'string'])
            ->add('color', ColorType::class, ['required' => false])
            ->add('priority', EnumType::class, ['class' => Priority::class, 'required' => false, 'expanded' => true, 'segmented' => true])
            ->add('createdAt', DateType::class, ['widget' => 'choice', 'years' => range(2020, 2030), 'span' => 2])
            ->add('blocked', null, ['required' => false, 'switch' => false]) // a boolean kept a checkbox
            // An entity: AutocompleteType (as guessed), on the route of this application (the default is app_crudit_client_autocomplete)
            ->add('referrer', AutocompleteType::class, ['class' => Client::class, 'route' => 'app_client_autocomplete', 'required' => false, 'help' => 'The client who sent this one', 'span' => 2])
            ->add('zones', ChoiceType::class, [
                'mapped' => false,
                'multiple' => true,
                'required' => false,
                'span' => 2,
                'choices' => ['North' => 'n', 'South' => 's', 'East' => 'e', 'West' => 'w', 'Côte d’Azur' => 'cst'],
                // Groups and preferred choices: the list flattens the groups and shows each choice once, in the order of the choices
                'group_by' => fn (string $value) => in_array($value, ['n', 's'], true) ? 'North-South' : 'East-West',
                'preferred_choices' => ['cst'],
                'data' => ['s'],
            ])
            ->add('description', GedmoTranslatableType::class, [
                'required' => true,
                'span' => 'full',
                'fields_options' => ['attr' => ['maxlength' => 255], 'constraints' => [new Length(max: 255)]],
            ])
            ->add('cron', CronExpressionType::class, ['required' => false, 'span' => 'full', 'help' => 'When the client is reminded'])
            // A file of VichUploaderBundle (lot 3.2.c): the client 1 has one, with its size and original name
            ->add('attachmentFile', VichFileType::class, [
                'label' => 'attachment.label',
                'required' => false,
                'allow_delete' => true,
                'help' => 'attachment.help',
                'translation_domain' => 'client_form',
                'span' => 2,
            ])
            // Collections (lot 3.2.c), not saved: the contacts in an order (sortable), the languages without
            ->add('contacts', CollectionType::class, [
                'label' => 'contacts.label',
                'entry_type' => ContactLineType::class,
                'entry_options' => ['translation_domain' => 'client_form'],
                'entry_label' => 'contacts.entry',
                'sortable' => 'position',
                'span' => 'full',
                'allow_add' => true,
                'allow_delete' => true,
                'mapped' => false,
                'required' => false,
                'translation_domain' => 'client_form',
                'data' => [
                    ['name' => 'Léa Martin', 'phone' => '06 12 34 56 78', 'position' => 1],
                    ['name' => 'Hugo Bernard', 'phone' => null, 'position' => 2],
                ],
            ])
            ->add('languages', CollectionType::class, [
                'label' => 'languages.label',
                'entry_type' => TextType::class,
                'mapped' => false,
                'required' => false,
                'translation_domain' => 'client_form',
                'data' => ['French', 'English'],
                'span' => 2,
            ]);
    }
}
