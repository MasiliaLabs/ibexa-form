<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Mail;

use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\IbexaFormBuilder\Site\SiteScope;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The address of an image that a site chose for its mails. What is kept is the content, not an address: an image that is moved or
 * published again is still found. The address is made for the site (its images variations, its files folder, its host), because a mail
 * is read far from the site and needs an absolute address on it.
 *
 * @internal
 */
final readonly class MailImages
{
    /** The rings that the package serves (`assets:install`) */
    public const string RINGS_PATH = '/bundles/masiliaibexaformbuilder/mail/hero-rings.png';
    private const int TTL = 300;

    public function __construct(
        private Repository $repository,
        private VariationHandler $variations,
        private SiteScope $scope,
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /** The scheme and the host of the site, as a mail has to name them */
    public function origin(Site $site): ?string
    {
        $host = $site->siteaccesses[0]->host ?? '';

        return $host === '' ? null : 'https://'.$host;
    }

    public function rings(Site $site): ?string
    {
        $origin = $this->origin($site);

        return $origin === null ? null : $origin.self::RINGS_PATH;
    }

    /** The absolute address of the image of a content in a variation; null when there is none (the content is gone, or has no image) */
    public function url(Site $site, int $contentId, string $variation): ?string
    {
        $item = $this->cache->getItem('masilia_form_mail_image.'.preg_replace('/[^A-Za-z0-9_.]/', '_', $site->identifier).'.'.$contentId.'.'.preg_replace('/[^A-Za-z0-9_.]/', '_', $variation));
        if ($item->isHit()) {
            $kept = $item->get();

            return is_string($kept) && $kept !== '' ? $kept : null;
        }

        $url = $this->make($site, $contentId, $variation);
        // what is not found is kept too (as an empty text): a missing image is not looked for again for each mail
        $this->cache->save($item->set($url ?? '')->expiresAfter(self::TTL));

        return $url;
    }

    private function make(Site $site, int $contentId, string $variation): ?string
    {
        $origin = $this->origin($site);
        if ($origin === null) {
            return null;
        }
        try {
            $content = $this->repository->sudo(static fn (Repository $repository): Content => $repository->getContentService()->loadContent($contentId));
            $field = $this->imageField($content);
            if ($field === null) {
                return null;
            }

            $uri = $this->scope->run($site, fn (): string => $this->variations->getVariation($field, $content->getVersionInfo(), $variation)->uri);
        } catch (Throwable $e) {
            $this->logger->notice('The image {content} of the mails of the site {site} cannot be used: {message}', ['content' => $contentId, 'site' => $site->identifier, 'message' => $e->getMessage()]);

            return null;
        }

        return self::absolute($uri, $origin);
    }

    /** The first image field that holds an image */
    private function imageField(Content $content): ?Field
    {
        foreach ($content->getFields() as $field) {
            if ($field->fieldTypeIdentifier === 'ibexa_image' && is_object($field->value) && property_exists($field->value, 'id') && ($field->value->id ?? null) !== null) {
                return $field;
            }
        }

        return null;
    }

    /**
     * An address of a file on the origin of the site (scheme, host, port): Ibexa gives a file the host of the request it is made in (the admin
     * the person works in, `localhost` in a worker), which is not the site's, so only the path of the file is kept.
     */
    public static function absolute(string $uri, string $origin): string
    {
        $path = $uri;
        $query = '';
        if (preg_match('#^https?://#i', $uri) === 1) {
            $file = parse_url($uri);
            if (!is_array($file)) {
                return $uri;
            }
            $path = $file['path'] ?? '/';
            $query = isset($file['query']) ? '?'.$file['query'] : '';
        } elseif (str_contains($uri, '?')) {
            [$path, $rest] = explode('?', $uri, 2);
            $query = '?'.$rest;
        }

        // A file name that came from an old site may hold a quote or a bracket: each segment is written as an address is, so the address
        // can be put in a style or an attribute whatever the name was.
        $segments = array_map(static fn (string $segment): string => rawurlencode(rawurldecode($segment)), explode('/', ltrim($path, '/')));

        return $origin.'/'.implode('/', $segments).$query;
    }
}
