<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Controller;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\Repository\Values\User\UserReference;
use Masilia\Bundle\IbexaForm\Controller\FormMailsApiController;
use Masilia\IbexaForm\Settings\MailSettings;
use Masilia\IbexaForm\Tests\Support\BuildsMailAdmin;
use Masilia\IbexaForm\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

final class FormMailsApiControllerTest extends TestCase
{
    use BuildsMailAdmin;

    private InMemoryMailSettingsStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryMailSettingsStore();
    }

    private function controller(int $userId = 0): FormMailsApiController
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference($userId));
        $controller = new FormMailsApiController(
            $this->siteLocator([$this->site(), $this->site('site_group', 'site', 'other.example.test', ['eng-GB'])], null),
            $this->mailEditor($this->store),
            $this->mailPreview($this->store),
            $this->mailImageInfo(),
            new NullLogger(),
            $permissions,
        );
        $container = new Container();
        $container->set('security.token_storage', new TokenStorage());
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<mixed>|null $body null for a request without a body */
    private function request(string $method, ?array $body): Request
    {
        return Request::create('/x', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function json(JsonResponse $response): array
    {
        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheSitesAreListedWithWhetherTheyHaveSettings(): void
    {
        $this->store->save(new MailSettings('site_group', ['primary' => '#111111']));

        $sites = $this->json($this->controller()->sites())['sites'];

        self::assertSame(['example_group', 'site_group'], array_column($sites, 'identifier'));
        self::assertSame([false, true], array_column($sites, 'saved'));
        self::assertSame('example', $sites[0]['design']);
    }

    public function testASiteIsReadAndAnUnknownOneIs404(): void
    {
        $found = $this->controller()->read('example_group');
        $missing = $this->controller()->read('nope');

        self::assertSame(200, $found->getStatusCode());
        self::assertSame('example_group', $this->json($found)['site']['identifier']);
        self::assertSame(404, $missing->getStatusCode());
        self::assertSame('unknown_site', $this->json($missing)['error']['code']);
    }

    public function testASaveIsKeptAndTheNewDocumentIsGivenBack(): void
    {
        $response = $this->controller()->save($this->request('PUT', ['tokens' => ['primary' => '#111111'], 'texts' => ['fr' => ['copyright' => '© x']]]), 'example_group');

        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($this->json($response)['saved']);
        self::assertSame(['primary' => '#111111'], $this->store->find('example_group')?->tokens);
        self::assertNull($this->store->find('example_group')?->updatedBy, 'nobody is logged in in this test');
    }

    public function testASaveKeepsWhoMadeIt(): void
    {
        $this->controller(14)->save($this->request('PUT', ['tokens' => ['primary' => '#111111']]), 'example_group');

        self::assertSame(14, $this->store->find('example_group')?->updatedBy);
    }

    public function testASaveThatIsNotValidIs422WithTheProblemsAndWritesNothing(): void
    {
        $response = $this->controller()->save($this->request('PUT', ['tokens' => ['primary' => 'red'], 'logo' => 12345]), 'example_group');

        self::assertSame(422, $response->getStatusCode());
        $body = $this->json($response);
        self::assertSame('invalid_settings', $body['error']['code']);
        self::assertSame(['tokens.primary', 'logo'], array_column($body['problems'], 'path'));
        self::assertNull($this->store->find('example_group'));
    }

    public function testABodyThatIsNotAnObjectIs400(): void
    {
        self::assertSame(400, $this->controller()->save($this->request('PUT', null), 'example_group')->getStatusCode());
        self::assertSame(400, $this->controller()->save($this->request('PUT', ['a', 'b']), 'example_group')->getStatusCode());
        self::assertSame(404, $this->controller()->save($this->request('PUT', []), 'nope')->getStatusCode());
    }

    public function testASiteGoesBackToItsDefaults(): void
    {
        $this->store->save(new MailSettings('example_group', ['primary' => '#111111']));

        $response = $this->controller()->reset('example_group');

        self::assertFalse($this->json($response)['saved']);
        self::assertNull($this->store->find('example_group'));
        self::assertSame(404, $this->controller()->reset('nope')->getStatusCode());
    }

    public function testThePreviewGivesTheHtmlOfTheMailWithTheSettingsOfTheBody(): void
    {
        $response = $this->controller()->preview($this->request('POST', ['mail' => 'recap', 'language' => 'fre-FR', 'settings' => ['tokens' => ['primary' => '#ff0000']]]), 'example_group');

        self::assertSame(200, $response->getStatusCode());
        $html = $this->json($response)['html'];
        self::assertStringContainsString('background-color: #ff0000', $html);
        self::assertStringContainsString('Voici une copie', $html);
        self::assertNull($this->store->find('example_group'), 'a preview writes nothing');
    }

    public function testAPreviewThatAsksForNonsenseIs400(): void
    {
        foreach ([
            ['mail' => 'newsletter', 'language' => 'eng-GB', 'settings' => []],
            ['mail' => 'team', 'language' => 'english', 'settings' => []],
            ['mail' => 'team', 'language' => 'eng-GB'],
            ['mail' => 'team', 'language' => 'eng-GB', 'settings' => 'x'],
        ] as $body) {
            self::assertSame(400, $this->controller()->preview($this->request('POST', $body), 'example_group')->getStatusCode(), json_encode($body));
        }
        self::assertSame(404, $this->controller()->preview($this->request('POST', ['mail' => 'team', 'language' => 'eng-GB', 'settings' => []]), 'nope')->getStatusCode());
    }

    public function testAPreviewOfSettingsThatAreNotValidIs422(): void
    {
        $response = $this->controller()->preview($this->request('POST', ['mail' => 'team', 'language' => 'eng-GB', 'settings' => ['tokens' => ['font' => 'a;b']]]), 'example_group');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['tokens.font'], array_column($this->json($response)['problems'], 'path'));
    }

    public function testTheThumbnailOfAnImageIsGivenAndAnUnknownOneIs404(): void
    {
        $found = $this->controller()->image(3936);
        $missing = $this->controller()->image(12345);

        self::assertSame(['contentId' => 3936, 'name' => 'Image 3936', 'thumbnail' => '/var/site/thumb.png'], $this->json($found));
        self::assertSame(404, $missing->getStatusCode());
    }
}
