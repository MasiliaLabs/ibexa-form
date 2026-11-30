<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Event;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Contracts\EventDispatcher\Event;

/** The Symfony form of a definition has been built and is not yet created: a listener may add to it or change it. */
final class FormBuildEvent extends Event
{
    public function __construct(
        public readonly FormBuilderInterface $builder,
        public readonly FormDefinition $definition,
        public readonly string $languageCode,
    ) {
    }
}
