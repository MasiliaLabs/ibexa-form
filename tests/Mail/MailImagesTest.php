<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Mail;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Variation\Values\ImageVariation;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Masilia\IbexaFormBuilder\Mail\MailImages;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailLook;
use PHPUnit\Framework\TestCase;
use stdClass;

final class MailImagesTest extends TestCase
{
    use BuildsMailLook;

    /** @param list<Field> $fields */
    private function repository(array $fields, bool $missing = false): Repository
    {
        $contents = $this->createMock(ContentService::class);
        if ($missing) {
            $contents->method('loadContent')->willThrowException(new NotFoundException('content', 99));
        } else {
            $contents->method('loadContent')->willReturn(new Content(['internalFields' => $fields, 'versionInfo' => new VersionInfo()]));
        }
        $repository = $this->createMock(Repository::class);
        $repository->method('getContentService')->willReturn($contents);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));

        return $repository;
    }

    private function imageField(?int $id = 12): Field
    {
        return new Field(['fieldDefIdentifier' => 'image', 'fieldTypeIdentifier' => 'ibexa_image', 'value' => (object) ['id' => $id], 'languageCode' => 'eng-GB']);
    }

    public function testAnAddressOfAFileIsOnTheHostOfTheSiteWhateverHostIbexaGaveIt(): void
    {
        self::assertSame('https://mattcch.ddev.site/var/site/storage/images/a.png', MailImages::absolute('/var/site/storage/images/a.png', 'https://mattcch.ddev.site'));
        self::assertSame('https://mattcch.ddev.site/var/a.png?v=2', MailImages::absolute('http://localhost/var/a.png?v=2', 'https://mattcch.ddev.site'), 'the host of a worker or of the admin is not the site\'s');
        self::assertSame('https://x.org/a.png', MailImages::absolute('a.png', 'https://x.org'));
    }

    public function testAFileNameFromAnOldSiteIsWrittenAsAnAddressIsSoItCanGoInAStyle(): void
    {
        $address = MailImages::absolute("/var/site/storage/images/4/it's (old) logo.png", 'https://mattcch.ddev.site');

        self::assertSame('https://mattcch.ddev.site/var/site/storage/images/4/it%27s%20%28old%29%20logo.png', $address);
        self::assertSame('https://mattcch.ddev.site/var/a%20b.png?v=2', MailImages::absolute('/var/a%20b.png?v=2', 'https://mattcch.ddev.site'), 'what was encoded is not encoded twice, and the query is kept');
    }

    public function testTheRingsAreServedByTheBundleOnTheHostOfTheSite(): void
    {
        self::assertSame('https://mattcch.ddev.site/bundles/masiliaibexaformbuilder/mail/hero-rings.png', $this->mailImages()->rings($this->site()));
        self::assertNull($this->mailImages()->rings($this->site(host: '')), 'a site without a host has no address');
    }

    public function testTheImageOfAContentIsAnAbsoluteAddressOnTheSite(): void
    {
        $variations = $this->createMock(VariationHandler::class);
        $variations->expects(self::once())->method('getVariation')->with(self::anything(), self::anything(), 'large')->willReturn(new ImageVariation(['uri' => 'http://localhost/var/site/storage/images/3/logo_large.png']));
        $images = $this->mailImages($variations, $this->repository([new Field(['fieldDefIdentifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string', 'value' => 'Logo']), $this->imageField()]));

        self::assertSame('https://mattcch.ddev.site/var/site/storage/images/3/logo_large.png', $images->url($this->site(), 3936, 'large'));
        self::assertSame('https://mattcch.ddev.site/var/site/storage/images/3/logo_large.png', $images->url($this->site(), 3936, 'large'), 'the second time it is the cache that answers (the handler is called once)');
    }

    public function testAContentWithoutAnImageHasNoAddress(): void
    {
        $images = $this->mailImages(null, $this->repository([new Field(['fieldDefIdentifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string', 'value' => new stdClass()]), $this->imageField(null)]));

        self::assertNull($images->url($this->site(), 5, 'large'));
    }

    public function testAContentThatIsGoneHasNoAddressAndTheMailIsNotStopped(): void
    {
        self::assertNull($this->mailImages(null, $this->repository([], missing: true))->url($this->site(), 99, 'large'));
    }

    public function testAVariationThatDoesNotExistHasNoAddress(): void
    {
        $variations = $this->createMock(VariationHandler::class);
        $variations->method('getVariation')->willThrowException(new NotFoundException('variation', 'nope'));

        self::assertNull($this->mailImages($variations, $this->repository([$this->imageField()]))->url($this->site(), 3, 'nope'));
    }
}
