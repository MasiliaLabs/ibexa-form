<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Masilia\IbexaFormBuilder\Persistence\DbalMailSettingsStore;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class DbalMailSettingsStoreTest extends TestCase
{
    private Connection $connection;
    private DbalMailSettingsStore $store;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = (new SchemaImporter())->importFromFile(__DIR__.'/../../src/bundle/Resources/config/storage/schema.yaml');
        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
        $this->store = new DbalMailSettingsStore($this->connection, new ArrayAdapter());
    }

    public function testASiteThatSetNothingHasNothing(): void
    {
        self::assertNull($this->store->find('example_group'));
    }

    public function testWhatASiteSetComesBackAsItWasWritten(): void
    {
        $this->store->save(new MailSettings(
            'example_group',
            ['primary' => '#065f46', 'name' => 'Example Site'],
            ['en' => ['copyright' => '© 2026 Example Site'], 'fr' => ['copyright' => '© 2026 Example Site — Rabat', 'tagline' => 'Café « été »']],
            3936,
            MailSettings::HERO_CONTENT,
            4001,
            1_800_000_000,
            14,
        ));

        $found = $this->store->find('example_group');

        self::assertNotNull($found);
        self::assertSame(['primary' => '#065f46', 'name' => 'Example Site'], $found->tokens);
        self::assertSame('Café « été »', $found->texts['fr']['tagline']);
        self::assertSame(3936, $found->logo);
        self::assertSame(MailSettings::HERO_CONTENT, $found->heroSource);
        self::assertSame(4001, $found->hero);
        self::assertSame(1_800_000_000, $found->updatedAt);
        self::assertSame(14, $found->updatedBy);
    }

    public function testWritingAgainReplacesWhatTheSiteHadAndKeepsOneRow(): void
    {
        $this->store->save(new MailSettings('site_group', ['primary' => '#111111'], [], 1));
        $this->store->save(new MailSettings('site_group', ['accent' => '#D5C28D'], ['en' => ['copyright' => 'x']]));

        $found = $this->store->find('site_group');

        self::assertNotNull($found);
        self::assertSame(['accent' => '#D5C28D'], $found->tokens);
        self::assertNull($found->logo);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_form_mail_settings'));
    }

    public function testTheSitesAreKeptApart(): void
    {
        $this->store->save(new MailSettings('a_group', ['primary' => '#111111']));
        $this->store->save(new MailSettings('b_group', ['primary' => '#222222']));

        self::assertSame(['primary' => '#111111'], $this->store->find('a_group')?->tokens);
        self::assertSame(['primary' => '#222222'], $this->store->find('b_group')?->tokens);
    }

    public function testSettingsThatSayNothingDeleteTheRow(): void
    {
        $this->store->save(new MailSettings('site_group', ['primary' => '#111111']));
        $this->store->save(new MailSettings('site_group'));

        self::assertNull($this->store->find('site_group'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM masilia_form_mail_settings'));
    }

    public function testDeleteForgetsWhatWasRead(): void
    {
        $this->store->save(new MailSettings('site_group', ['primary' => '#111111']));
        self::assertNotNull($this->store->find('site_group'));

        $this->store->delete('site_group');

        self::assertNull($this->store->find('site_group'), 'the cache does not keep a deleted site');
    }

    public function testWhatWasReadIsKeptUntilTheSiteIsWritten(): void
    {
        $this->store->save(new MailSettings('site_group', ['primary' => '#111111']));
        $this->store->find('site_group');
        // another process changes the row without going through the store: the cache answers
        $this->connection->update('masilia_form_mail_settings', ['tokens' => '{"primary":"#999999"}'], ['site_identifier' => 'site_group']);

        self::assertSame(['primary' => '#111111'], $this->store->find('site_group')?->tokens);

        $this->store->save(new MailSettings('site_group', ['primary' => '#333333']));
        self::assertSame(['primary' => '#333333'], $this->store->find('site_group')?->tokens, 'writing forgets what was kept');
    }

    public function testWhatIsNotNormalIsIgnoredWhenRead(): void
    {
        $this->connection->insert('masilia_form_mail_settings', [
            'site_identifier' => 'broken_group',
            'tokens' => '{"primary":"#111111","radius":12,"bad":["x"]}',
            'texts' => '{"en":{"copyright":"ok","tagline":7},"fr":"nope"}',
            'images' => 'not json',
            'updated_at' => 1,
        ]);

        $found = $this->store->find('broken_group');

        self::assertNotNull($found);
        self::assertSame(['primary' => '#111111'], $found->tokens);
        self::assertSame(['en' => ['copyright' => 'ok']], $found->texts);
        self::assertNull($found->logo);
    }
}
