<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Bundle;

use Ibexa\AdminUi\Menu\Event\ConfigureMenuEvent;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Bundle\IbexaFormBuilder\EventListener\MainMenuBuilderListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class MainMenuBuilderListenerTest extends TestCase
{
    private function menu(bool $granted, bool $withAdminGroup = true): ItemInterface
    {
        $factory = new MenuFactory();
        $menu = $factory->createItem('root');
        if ($withAdminGroup) {
            $menu->addChild('main__admin');
        }
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => $granted && $attribute->module === 'masilia_form' && $attribute->function === 'manage_mails');

        (new MainMenuBuilderListener($checker))->onMainMenuConfigure(new ConfigureMenuEvent($factory, $menu));

        return $menu;
    }

    public function testTheMailsAreInTheAdminGroupForTheRoleThatManagesThem(): void
    {
        $item = $this->menu(true)->getChild('main__admin')?->getChild(MainMenuBuilderListener::ITEM);

        self::assertNotNull($item);
        self::assertSame('message-email', $item->getExtra('icon'));
        self::assertSame('mails.menu', $item->getLabel());
        self::assertSame('masilia_ibexa_form_builder', $item->getExtra('translation_domain'));
    }

    public function testNobodyElseSeesIt(): void
    {
        self::assertNull($this->menu(false)->getChild('main__admin')?->getChild(MainMenuBuilderListener::ITEM));
    }

    public function testWithoutTheAdminGroupNothingBreaks(): void
    {
        self::assertNull($this->menu(true, false)->getChild(MainMenuBuilderListener::ITEM));
    }
}
