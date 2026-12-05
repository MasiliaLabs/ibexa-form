<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Admin;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Throwable;

/**
 * What the page shows of an image a person picked for the mails of a site: its name and a thumbnail. The content is loaded as the
 * person who is logged in, so what they may not read is refused, as it is for the Universal Discovery Widget that they picked it in.
 *
 * @internal
 */
final readonly class MailImageInfo
{
    /** The variation of the thumbnail, one that the core has: the same as the widget shows */
    private const string THUMBNAIL = 'medium';

    public function __construct(private ContentService $contents, private VariationHandler $variations)
    {
    }

    /**
     * @return array{contentId: int, name: string, thumbnail: string}
     *
     * @throws MailImageProblem
     */
    public function of(int $contentId): array
    {
        try {
            $content = $this->contents->loadContent($contentId);
        } catch (NotFoundException) {
            throw new MailImageProblem(sprintf('There is no content %d.', $contentId), 404);
        } catch (UnauthorizedException) {
            throw new MailImageProblem(sprintf('You may not read the content %d.', $contentId), 403);
        }

        $field = self::imageField($content);
        if ($field === null) {
            throw new MailImageProblem(sprintf('The content %d has no image.', $contentId), 422);
        }

        try {
            $uri = $this->variations->getVariation($field, $content->getVersionInfo(), self::THUMBNAIL)->uri;
        } catch (Throwable) {
            throw new MailImageProblem(sprintf('The image of the content %d cannot be shown.', $contentId), 422);
        }

        return ['contentId' => $contentId, 'name' => $content->getName() ?? '#'.$contentId, 'thumbnail' => self::path($uri)];
    }

    /**
     * The same for an image that was saved, and may be gone or hidden from this person since: it is then marked, not refused.
     *
     * @return array{contentId: int, name: string|null, thumbnail: string|null, unavailable: bool}
     */
    public function ofSaved(int $contentId): array
    {
        try {
            return $this->of($contentId) + ['unavailable' => false];
        } catch (MailImageProblem) {
            return ['contentId' => $contentId, 'name' => null, 'thumbnail' => null, 'unavailable' => true];
        }
    }

    private static function imageField(Content $content): ?Field
    {
        foreach ($content->getFields() as $field) {
            if ($field->fieldTypeIdentifier === 'ibexa_image' && is_object($field->value) && property_exists($field->value, 'id') && ($field->value->id ?? null) !== null) {
                return $field;
            }
        }

        return null;
    }

    /** Only the path of the address: the admin shows the image from the host it is on, whatever host the variation was given */
    private static function path(string $uri): string
    {
        if (preg_match('#^https?://#i', $uri) !== 1) {
            return $uri;
        }
        $parts = parse_url($uri);

        return is_array($parts) ? ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '') : $uri;
    }
}
