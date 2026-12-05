<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\EventListener;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use Knp\Menu\ItemInterface;
use Masilia\Bundle\IbexaFormBuilder\Controller\FormMailsController;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * "Form mails" in the Admin group of the main menu, for the people whose role has `masilia_form/manage_mails`.
 *
 * @internal
 */
final readonly class MainMenuBuilderListener implements EventSubscriberInterface
{
    public const string ITEM = 'main__admin__masilia_form_mails';

    public function __construct(private AuthorizationCheckerInterface $authorization)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMenuEvent::MAIN_MENU => ['onMainMenuConfigure', 0]];
    }

    public function onMainMenuConfigure(ConfigureMenuEvent $event): void
    {
        $admin = $event->getMenu()->getChild('main__admin');
        if (!$admin instanceof ItemInterface || !$this->authorization->isGranted(new Attribute('masilia_form', 'manage_mails'))) {
            return;
        }

        $admin->addChild(self::ITEM, ['route' => FormMailsController::ROUTE_LIST])
            ->setLabel('mails.menu')
            ->setExtra('translation_domain', 'masilia_ibexa_form_builder')
            ->setExtra('icon', 'message-email')
            ->setExtra('orderNumber', 157);
    }
}
