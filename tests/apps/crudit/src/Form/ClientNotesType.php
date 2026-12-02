<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The notes of a client, edited in a tab of its record (lot 3.3.b): saved, the form comes back to its tab; too long
 * (a constraint of the form, to test it), it is shown again in its tab with its error.
 */
class ClientNotesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('notes', TextareaType::class, ['label' => 'field.notes', 'required' => false, 'constraints' => [new Length(max: 500)]]);
    }
}
