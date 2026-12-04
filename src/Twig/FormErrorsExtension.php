<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Twig;

use Lle\CruditBundle\Builder\FormErrorSummaryBuilder;
use Symfony\Component\Form\FormView;
use Twig\Attribute\AsTwigFunction;

/**
 * `crudit_form_errors(form)`: the props `errors` of the component `Form:ErrorSummary` of CruditUiBundle for a form
 * (lot 3.2.d, see FormErrorSummaryBuilder).
 */
class FormErrorsExtension
{
    public function __construct(private readonly FormErrorSummaryBuilder $builder)
    {
    }

    /**
     * @return list<array{message: string, target: string|null}>
     */
    #[AsTwigFunction('crudit_form_errors')]
    public function errors(FormView $form): array
    {
        return $this->builder->build($form);
    }
}
