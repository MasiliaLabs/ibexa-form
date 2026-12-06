<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Controller;

use Masilia\Bundle\IbexaForm\Controller\FormMailsApiController;
use Masilia\Bundle\IbexaForm\Controller\FormMailsController;
use Masilia\IbexaForm\Tests\Support\BuildsMailAdmin;
use Masilia\IbexaForm\Tests\Support\InMemoryMailSettingsStore;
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
        $controller = new FormMailsApiController($this->siteLocator([$this->site()], null), $this->mailEditor($store), $this->mailPreview($store), $this->mailImageInfo(), new NullLogger(), $this->createStub(\Ibexa\Contracts\Core\Repository\PermissionResolver::class));
        $controller->setContainer($this->container($granted));

        return $controller;
    }

    public function testTheListAndTheEditorAreDrawnForTheSite(): void
    {
        self::assertSame('list:-', $this->pages()->page()->getContent());
        self::assertSame('edit:example_group', $this->pages()->edit('example_group')->getContent());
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
                self::fail($controller::class.' lets anyone in');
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
