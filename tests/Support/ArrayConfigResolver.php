<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Support;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaForm\Settings\FormSettings;

/** A config resolver that answers from an array: the settings of a site, as the tests say them. */
final class ArrayConfigResolver implements ConfigResolverInterface
{
    /** @param array<string, mixed> $parameters The settings of the namespace "masilia_ibexa_form", by dotted name */
    public function __construct(private readonly array $parameters = [])
    {
    }

    /** @param array<string, mixed> $parameters */
    public static function settings(array $parameters = []): FormSettings
    {
        return new FormSettings(new self($parameters));
    }

    public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
    {
        return $this->parameters[$paramName];
    }

    public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
    {
        return array_key_exists($paramName, $this->parameters);
    }

    public function getDefaultNamespace(): string
    {
        return 'masilia_ibexa_form';
    }

    public function setDefaultNamespace(string $defaultNamespace): void
    {
    }
}
