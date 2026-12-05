<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Persistence;

use Doctrine\DBAL\Connection;
use JsonException;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettingsStore;
use Psr\Cache\CacheItemPoolInterface;
use stdClass;

/**
 * The settings of the mails, in the table `masilia_form_mail_settings` (one row for each site). The rows are read for each mail that a
 * worker sends, so what was read is kept in the cache of the application, and forgotten when the site is written.
 *
 * @internal
 */
final readonly class DbalMailSettingsStore implements MailSettingsStore
{
    public const string TABLE = 'masilia_form_mail_settings';

    public function __construct(private Connection $connection, private CacheItemPoolInterface $cache)
    {
    }

    public function find(string $site): ?MailSettings
    {
        $item = $this->cache->getItem($this->key($site));
        if ($item->isHit()) {
            $stored = $item->get();

            return is_array($stored) ? $this->fromArray($site, $stored) : null;
        }

        $row = $this->connection->fetchAssociative('SELECT tokens, texts, images, updated_at, updated_by FROM '.self::TABLE.' WHERE site_identifier = ?', [$site]);
        $stored = $row === false ? false : $row;
        $this->cache->save($item->set($stored)->expiresAfter(3600));

        return is_array($stored) ? $this->fromArray($site, $stored) : null;
    }

    public function save(MailSettings $settings): void
    {
        if ($settings->isEmpty()) {
            $this->delete($settings->site);

            return;
        }

        $images = array_filter(['logo' => $settings->logo, 'hero_source' => $settings->heroSource, 'hero' => $settings->hero], static fn (mixed $value): bool => $value !== null);
        $columns = [
            'tokens' => $this->json($settings->tokens),
            'texts' => $this->json($settings->texts),
            'images' => $this->json($images),
            'updated_at' => $settings->updatedAt ?? time(),
            'updated_by' => $settings->updatedBy,
        ];

        // update, then insert when nothing was updated: the same on every platform, without a transaction for a single row
        $updated = $this->connection->update(self::TABLE, $columns, ['site_identifier' => $settings->site]);
        if ($updated === 0 && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE.' WHERE site_identifier = ?', [$settings->site]) === 0) {
            $this->connection->insert(self::TABLE, ['site_identifier' => $settings->site] + $columns);
        }
        $this->cache->deleteItem($this->key($settings->site));
    }

    public function delete(string $site): void
    {
        $this->connection->delete(self::TABLE, ['site_identifier' => $site]);
        $this->cache->deleteItem($this->key($site));
    }

    /** @param array<string, mixed> $row */
    private function fromArray(string $site, array $row): MailSettings
    {
        $images = $this->decode($row['images'] ?? '');
        $logo = $images['logo'] ?? null;
        $hero = $images['hero'] ?? null;
        $source = $images['hero_source'] ?? null;

        return new MailSettings(
            $site,
            array_filter($this->decode($row['tokens'] ?? ''), static fn (mixed $value, mixed $key): bool => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH),
            $this->texts($this->decode($row['texts'] ?? '')),
            is_int($logo) ? $logo : null,
            is_string($source) ? $source : null,
            is_int($hero) ? $hero : null,
            is_numeric($row['updated_at'] ?? null) ? (int) $row['updated_at'] : null,
            is_numeric($row['updated_by'] ?? null) ? (int) $row['updated_by'] : null,
        );
    }

    /**
     * @param array<mixed> $texts
     *
     * @return array<string, array<string, string>>
     */
    private function texts(array $texts): array
    {
        $clean = [];
        foreach ($texts as $language => $keys) {
            if (!is_string($language) || !is_array($keys)) {
                continue;
            }
            foreach ($keys as $key => $text) {
                if (is_string($key) && is_string($text)) {
                    $clean[$language][$key] = $text;
                }
            }
        }

        return $clean;
    }

    /** @return array<mixed> */
    private function decode(mixed $json): array
    {
        try {
            $decoded = is_string($json) && $json !== '' ? json_decode($json, true, 8, JSON_THROW_ON_ERROR) : [];
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<mixed> $value */
    private function json(array $value): string
    {
        return json_encode($value === [] ? new stdClass() : $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function key(string $site): string
    {
        return 'masilia_form_mail_settings.'.preg_replace('/[^A-Za-z0-9_.]/', '_', $site);
    }
}
