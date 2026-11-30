<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\EventListener;

use Ibexa\Contracts\DoctrineSchema\Event\SchemaBuilderEvent;
use Ibexa\Contracts\DoctrineSchema\SchemaBuilderEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Adds the tables of the submissions to the schema Ibexa builds (the install, `ibexa:doctrine:schema:dump-sql`). @internal */
final readonly class BuildSchemaSubscriber implements EventSubscriberInterface
{
    public function __construct(private string $schemaFilePath)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [SchemaBuilderEvents::BUILD_SCHEMA => ['onBuildSchema', 250]];
    }

    public function onBuildSchema(SchemaBuilderEvent $event): void
    {
        $event->getSchemaBuilder()->importSchemaFromFile($this->schemaFilePath);
    }
}
