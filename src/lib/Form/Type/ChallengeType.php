<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The field of the anti-spam question: the widget of the page puts the solution of the challenge in it (a hidden field), and nothing of
 * it is an answer, so it is not mapped.
 *
 * @internal
 */
final class ChallengeType extends AbstractType
{
    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // a hidden field sends its errors to the form (error_bubbling): this one keeps them, so that the page shows them beside the widget
        $resolver->setDefaults(['mapped' => false, 'required' => false, 'invisible' => false, 'error_bubbling' => false]);
        $resolver->setAllowedTypes('invisible', 'bool');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['invisible'] = $options['invisible'];
    }
}
