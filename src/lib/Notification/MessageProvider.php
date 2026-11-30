<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Notification;

use Ibexa\Contracts\Messenger\Transport\MessageProviderInterface;

/** The notifications go through the transport of Ibexa's messenger: a visitor does not wait for the mail. @internal */
final class MessageProvider implements MessageProviderInterface
{
    public function getHandledClasses(): iterable
    {
        return [SubmissionNotificationMessage::class];
    }
}
