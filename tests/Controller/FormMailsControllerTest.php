<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Controller;

use Masilia\Bundle\IbexaFormBuilder\Controller\FormMailsApiController;
use Masilia\Bundle\IbexaFormBuilder\Controller\FormMailsController;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailAdmin;
use Masilia\IbexaFormBuilder\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** The pages and the API of the mails are for the roles that have `masilia_form/manage_mails`, and for nobody else. */
final class FormMailsControllerTest extends TestCase
{
    use BuildsMailAdmin;

    private function container(bool $granted): Container
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        // the page asks first whether the person is logged in (Ibexa's check), then for the function of the policy
        $checker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => is_string($attribute)
            ? true
            : $granted && $attribute->module === 'masilia_form' && $attribute->function === 'manage_mails');
        $container = new Container();
        $container->set('security.authorization_checker', $checker);
        $container->set('twig', new Environment(new ArrayLoader([FormMailsController::TEMPLATE => '{{ view }}:{{ site ? site.identifier : "-" }}'])));

        return $container;
    }

    private function pages(bool $granted = true): FormMailsController
    {
        $controller = new FormMailsController($this->siteLocator([$this->site()], null));
        $controller->setContainer($this->container($granted));

        return $controller;
    }

    private function api(bool $granted = true): FormMailsApiController
    {
        $store = new InMemoryMailSettingsStore();
        $controller = new FormMailsApiController($this->siteLocator([$this->site()], null), $this->mailEditor($store), $this->mailPreview($store), $this->mailImageInfo(), new NullLogger());
        $controller->setContainer($this->container($granted));

        return $controller;
    }

    public function testTheListAndTheEditorAreDrawnForTheSite(): void
    {
        self::assertSame('list:-', $this->pages()->page()->getContent());
        self::assertSame('edit:mattcch_group', $this->pages()->edit('mattcch_group')->getContent());
    }

    public function testASiteThatDoesNotExistIs404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->pages()->edit('nope');
    }

    public function testWithoutTheFunctionOfTheRoleNeitherThePagesNorTheApiAreOpen(): void
    {
        foreach ([$this->pages(false), $this->api(false)] as $controller) {
            try {
                $controller->performAccessCheck();
                self::fail(get_class($controller).' lets anyone in');
            } catch (AccessDeniedException) {
                self::assertTrue(true);
            }
        }
    }

    public function testWithTheFunctionOfTheRoleThePagesAndTheApiAreOpen(): void
    {
        $this->pages()->performAccessCheck();
        $this->api()->performAccessCheck();

        $this->expectNotToPerformAssertions();
    }
}
