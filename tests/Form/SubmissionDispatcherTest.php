<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Form;

use Ibexa\ContentForms\Event\FormActionEvent;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Tests\Support\SubmittedForm;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class SubmissionDispatcherTest extends TestCase
{
    public function testTheProcessorsAreToldFirstOfTheSubmissionThenOfTheAction(): void
    {
        $forms = new TestForms();
        $events = new EventDispatcher();
        $seen = [];
        foreach ([SubmissionDispatcher::EVENT, SubmissionDispatcher::EVENT.'.'.SubmissionDispatcher::ACTION] as $name) {
            $events->addListener($name, static function (FormActionEvent $event, string $eventName) use (&$seen): void {
                $seen[] = [$eventName, $event->getClickedButton(), $event->getData()->context->contentId];
            });
        }

        $dispatcher = new SubmissionDispatcher();
        $dispatcher->setEventDispatcher($events);
        $sent = SubmittedForm::send($forms, SubmittedForm::definition(), ['f_name' => 'Ada']);

        $dispatcher->submit($sent->form, $sent->data);

        self::assertSame([['masilia_form.submit', 'submit', 42], ['masilia_form.submit.submit', 'submit', 42]], $seen);
    }
}
