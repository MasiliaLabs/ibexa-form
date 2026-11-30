<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Definition;

/** A page of the form: the questions of a step are shown together, a form with one step shows it as a single page. */
final readonly class Step
{
    public function __construct(
        public string $id,
        public string $title = '',
    ) {
    }
}
