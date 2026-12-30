<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * A client referred by the client of the record, added under the sublist of its tab (lot 3.3.c): once added, the form
 * comes back open for the next one; without a name, it is shown again open, with its error.
 */
class ReferredClientType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'field.name', 'empty_data' => '', 'constraints' => [new NotBlank()]])
            ->add('email', EmailType::class, ['label' => 'field.email', 'required' => false])
            ->add('amount', NumberType::class, ['label' => 'field.amount', 'required' => false, 'scale' => 2]);
    }
}
