<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Admin;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Contracts\Core\Variation\Values\ImageVariation;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\IbexaFormBuilder\Admin\MailImageInfo;
use Masilia\IbexaFormBuilder\Admin\MailImageProblem;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MailImageInfoTest extends TestCase
{
    private ContentService&MockObject $contents;
    private VariationHandler&MockObject $variations;

    protected function setUp(): void
    {
        $this->contents = $this->createMock(ContentService::class);
        $this->variations = $this->createMock(VariationHandler::class);
    }

    private function info(): MailImageInfo
    {
        return new MailImageInfo($this->contents, $this->variations);
    }

    /** @param list<Field> $fields */
    private function content(array $fields, string $name = 'Logo of the site'): void
    {
        $content = $this->createMock(Content::class);
        $content->method('getFields')->willReturn($fields);
        $content->method('getName')->willReturn($name);
        $content->method('getVersionInfo')->willReturn($this->createMock(VersionInfo::class));
        $this->contents->method('loadContent')->willReturn($content);
    }

    private function image(?int $id = 4): Field
    {
        return new Field(['fieldDefIdentifier' => 'image', 'fieldTypeIdentifier' => 'ibexa_image', 'value' => (object) ['id' => $id], 'languageCode' => 'eng-GB']);
    }

    public function testAnImageIsItsNameAndAThumbnailWithoutAHost(): void
    {
        $this->content([$this->image()]);
        $this->variations->expects(self::once())->method('getVariation')->with(self::anything(), self::anything(), 'medium')->willReturn(new ImageVariation(['uri' => 'http://localhost/var/site/storage/images/4/logo_medium.png?v=1']));

        self::assertSame(['contentId' => 9, 'name' => 'Logo of the site', 'thumbnail' => '/var/site/storage/images/4/logo_medium.png?v=1'], $this->info()->of(9));
    }

    public function testAContentThatDoesNotExistIs404(): void
    {
        $this->contents->method('loadContent')->willThrowException(new NotFoundException('content', 9));

        try {
            $this->info()->of(9);
            self::fail('a missing content is refused');
        } catch (MailImageProblem $e) {
            self::assertSame(404, $e->status);
        }
    }

    public function testAContentThePersonMayNotReadIs403(): void
    {
        $this->contents->method('loadContent')->willThrowException(new UnauthorizedException('content', 'read'));

        try {
            $this->info()->of(9);
            self::fail('a content that is not readable is refused');
        } catch (MailImageProblem $e) {
            self::assertSame(403, $e->status);
        }
    }

    public function testAContentWithoutAnImageIs422(): void
    {
        $this->content([new Field(['fieldDefIdentifier' => 'name', 'fieldTypeIdentifier' => 'ibexa_string', 'value' => 'x', 'languageCode' => 'eng-GB']), $this->image(null)]);

        $this->expectException(MailImageProblem::class);
        $this->expectExceptionMessage('has no image');

        $this->info()->of(9);
    }

    public function testAVariationThatCannotBeMadeIs422(): void
    {
        $this->content([$this->image()]);
        $this->variations->method('getVariation')->willThrowException(new NotFoundException('variation', 'medium'));

        try {
            $this->info()->of(9);
            self::fail('a thumbnail that cannot be made is refused');
        } catch (MailImageProblem $e) {
            self::assertSame(422, $e->status);
        }
    }

    public function testAnImageThatWasSavedAndIsGoneIsMarkedAndNotRefused(): void
    {
        $this->contents->method('loadContent')->willThrowException(new NotFoundException('content', 9));

        self::assertSame(['contentId' => 9, 'name' => null, 'thumbnail' => null, 'unavailable' => true], $this->info()->ofSaved(9));
    }
}
