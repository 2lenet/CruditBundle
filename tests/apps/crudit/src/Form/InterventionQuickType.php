<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * An intervention planned from the record of its client, under the sublist of the tab "Planning" (lot 3.3.c): an
 * element of another CRUD than the record, linked to it by `client`.
 */
class InterventionQuickType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reference', TextType::class, ['label' => 'field.reference', 'empty_data' => '', 'constraints' => [new NotBlank()]])
            ->add('technician', TextType::class, ['label' => 'field.technician', 'required' => false]);
    }
}
