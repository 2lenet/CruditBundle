<?php

namespace Lle\CruditBundle\Form\Type;

use Lle\CruditBundle\Contracts\SanitizerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CKEditorType extends AbstractType
{
    public function __construct(protected SanitizerInterface $sanitizer)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['sanitize']) {
            return;
        }

        // The HTML is displayed with |raw: remove anything that runs a script (on* attributes, javascript: links...)
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $data = $event->getData();
            if (is_string($data) && $data !== '') {
                $event->setData($this->sanitizer->sanitize($data));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // false for trusted HTML only (mail templates written by administrators...)
        $resolver->setDefault('sanitize', true);
        $resolver->setAllowedTypes('sanitize', 'bool');
    }

    public function getParent(): ?string
    {
        return \FOS\CKEditorBundle\Form\Type\CKEditorType::class;
    }
}
